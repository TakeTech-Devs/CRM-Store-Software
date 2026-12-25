<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

class UpdateController extends Controller
{
    // Only these specific asset subfolders are updated — not all of public/,
    // so index.php, .htaccess, and the public/storage symlink (backup
    // downloads) are never touched by an update.
    private const UPDATED_FOLDERS = [
        'app',
        'resources',
        'routes',
        'database',
        'public/assets/css',
        'public/assets/js',
        'public/assets/img',
        'public/assets/scss',
    ];
    private const MAX_ATTEMPTS = 3;

    // The dashboard notice asks the update server at most this often (a failed ask is retried sooner).
    private const NOTICE_CACHE_KEY = 'update_notice_latest';
    private const NOTICE_OK_SECONDS = 3600;
    private const NOTICE_FAIL_SECONDS = 900;

    public function checkForUpdate()
    {
        try {
            $manifest = $this->fetchManifest();
            $currentVersion = $this->currentVersion();
            $this->rememberLatestVersion($manifest['version'], self::NOTICE_OK_SECONDS);

            return response()->json([
                'status' => 200,
                'data' => [
                    'current_version' => $currentVersion,
                    'latest_version' => $manifest['version'],
                    'has_update' => version_compare($manifest['version'], $currentVersion, '>'),
                ],
            ]);
        } catch (Throwable $th) {
            return response()->json(['status' => 500, 'message' => $th->getMessage()], 500);
        }
    }

    /**
     * For the dashboard banner. Never an error: if the update server cannot be reached the answer is
     * simply "no update". The answer is remembered for an hour, because this app runs on a
     * single-threaded PHP server and an offline PC must not wait on the network at every dashboard load.
     */
    public function updateNotice()
    {
        $current = $this->currentVersion();
        $latest  = $this->latestKnownVersion();

        return response()->json([
            'status' => 200,
            'data'   => [
                'current_version' => $current,
                'latest_version'  => $latest,
                'has_update'      => $latest !== null && version_compare($latest, $current, '>'),
            ],
        ]);
    }

    private function latestKnownVersion(): ?string
    {
        try {
            $remembered = Cache::store('file')->get(self::NOTICE_CACHE_KEY);
            if (is_array($remembered)) {
                return $remembered['version'];
            }
        } catch (Throwable $e) {
            // no cache available: ask the server instead of failing
        }

        try {
            $version = $this->fetchManifest(3)['version'];
            $this->rememberLatestVersion($version, self::NOTICE_OK_SECONDS);
        } catch (Throwable $e) {
            $version = null;
            $this->rememberLatestVersion(null, self::NOTICE_FAIL_SECONDS);
        }

        return $version;
    }

    private function rememberLatestVersion(?string $version, int $seconds): void
    {
        try {
            Cache::store('file')->put(self::NOTICE_CACHE_KEY, ['version' => $version], now()->addSeconds($seconds));
        } catch (Throwable $e) {
            // ignore
        }
    }

    public function applyUpdate()
    {
        // Applying an update (download, unzip, copy files, run migrations) can take longer
        // than PHP's default 30s limit, especially on a slow disk or connection. Hitting
        // that limit is a fatal error, not an exception, so none of the handling below
        // would run: the log row would stay "pending" and the files could be left
        // half-copied. Don't let a time limit, or the browser tab closing, cut it short.
        @set_time_limit(0);
        ignore_user_abort(true);

        try {
            $manifest = $this->fetchManifest();
            $currentVersion = $this->currentVersion();

            if (!version_compare($manifest['version'], $currentVersion, '>')) {
                return response()->json(['status' => 200, 'message' => 'Already up to date.']);
            }
        } catch (Throwable $th) {
            return response()->json(['status' => 500, 'message' => $th->getMessage()], 500);
        }

        $logId = DB::table('update_log')->insertGetId([
            'previous_version' => $currentVersion,
            'new_version' => $manifest['version'],
            'status' => 'pending',
            'attempt_count' => 0,
            'started_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        
        // Missing PHP extensions won't fix themselves on retry — fail fast
        // instead of burning all 3 attempts on something that can't succeed.
        if (!class_exists('ZipArchive')) {
            $message = "This server's PHP is missing the 'zip' extension, required to apply updates. "
                . "Enable it in php.ini (uncomment extension=zip) and restart the server, then try again.";
            DB::table('update_log')->where('id', $logId)->update([
                'status' => 'failed',
                'error_message' => $message,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);
            return response()->json(['status' => 500, 'message' => $message], 500);
        }

        $tempZip = storage_path('app' . DIRECTORY_SEPARATOR . 'update-' . $manifest['version'] . '.zip');
        $tempExtractDir = storage_path('app' . DIRECTORY_SEPARATOR . 'update-extract-' . $manifest['version']);

        $lastError = null;
        $success = false;

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            DB::table('update_log')->where('id', $logId)->update([
                'attempt_count' => $attempt,
                'updated_at' => now(),
            ]);

            try {
                $this->cleanupTemp($tempZip, $tempExtractDir);

                $this->downloadZip($manifest['download_url'], $tempZip);
                $this->extractZip($tempZip, $tempExtractDir);
                $changedFiles = $this->applyExtractedFolders($tempExtractDir);

                Artisan::call('migrate', ['--force' => true]);
                $migrationsOutput = trim(Artisan::output());
                Artisan::call('route:clear');
                Artisan::call('view:clear');

                DB::table('update_log')->where('id', $logId)->update([
                    'status' => 'success',
                    'changed_files' => json_encode($changedFiles),
                    'migrations_run' => json_encode($migrationsOutput !== '' ? explode("\n", $migrationsOutput) : []),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);

                $success = true;
                break;
            } catch (Throwable $th) {
                $lastError = $th->getMessage();
            } finally {
                $this->cleanupTemp($tempZip, $tempExtractDir);
            }
        }

        if (!$success) {
            DB::table('update_log')->where('id', $logId)->update([
                'status' => 'failed',
                'error_message' => $lastError,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'status' => 500,
                'message' => 'Update failed after ' . self::MAX_ATTEMPTS . ' attempts: ' . $lastError,
            ], 500);
        }

        return response()->json([
            'status' => 200,
            'message' => 'Update applied successfully.',
            'data' => ['version' => $manifest['version']],
        ]);
    }

    public function history()
    {
        $logs = DB::table('update_log')->orderByDesc('id')->get();

        return response()->json(['status' => 200, 'data' => $logs]);
    }

    private function currentVersion(): string
    {
        return DB::table('update_log')
            ->where('status', 'success')
            ->orderByDesc('id')
            ->value('new_version') ?? '1.0.0';
    }

    // The update server is https. PHP on Windows only trusts a site's certificate if
    // php.ini points curl.cainfo / openssl.cafile at a CA list, and a standalone PHP
    // (as opposed to the one bundled with XAMPP) usually has none, failing with
    // "cURL error 60: unable to get local issuer certificate". Verification stays ON;
    // the app just brings its own CA list so updates don't depend on each PC's php.ini.
    // The file lives under resources/, so it is refreshed by updates like everything else.
    private function http(int $timeout)
    {
        $bundle = resource_path('certs/cacert.pem');

        return Http::timeout($timeout)->withOptions([
            'verify' => is_file($bundle) ? $bundle : true,
        ]);
    }

    private function fetchManifest(int $timeout = 10): array
    {
        $manifestUrl = config('update.manifest_url');
        if (!$manifestUrl) {
            throw new \Exception('Update server is not configured.');
        }

        $response = $this->http($timeout)->get($manifestUrl);
        if (!$response->successful()) {
            throw new \Exception('Could not reach the update server.');
        }

        $manifest = $response->json();
        if (empty($manifest['version']) || empty($manifest['download_url'])) {
            throw new \Exception('Update server returned an invalid manifest.');
        }

        return $manifest;
    }

    private function downloadZip(string $url, string $destination): void
    {
        $response = $this->http(300)->get($url);
        if (!$response->successful()) {
            throw new \Exception('Failed to download update package (HTTP ' . $response->status() . ').');
        }
        file_put_contents($destination, $response->body());
    }

    private function extractZip(string $zipPath, string $extractTo): void
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \Exception('Could not open the downloaded update package.');
        }
        mkdir($extractTo, 0777, true);
        $zip->extractTo($extractTo);
        $zip->close();
    }

    // Only ever copies the allowed folders — anything else present in the
    // zip is ignored, even if the uploaded package contained it by mistake.
    private function applyExtractedFolders(string $extractDir): array
    {
        $changedFiles = [];
        foreach (self::UPDATED_FOLDERS as $folder) {
            $source = $extractDir . DIRECTORY_SEPARATOR . $folder;
            if (is_dir($source)) {
                $changedFiles = array_merge($changedFiles, $this->copyDirectory($source, base_path($folder)));
            }
        }

        return $changedFiles;
    }

    private function copyDirectory(string $source, string $destination): array
    {
        $changed = [];

        if (!is_dir($destination)) {
            mkdir($destination, 0777, true);
        }

        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($items as $item) {
            $relativePath = substr($item->getPathname(), strlen($source) + 1);
            $target = $destination . DIRECTORY_SEPARATOR . $relativePath;

            if ($item->isDir()) {
                if (!is_dir($target)) {
                    mkdir($target, 0777, true);
                }
            } else {
                copy($item->getPathname(), $target);
                $changed[] = $relativePath;
            }
        }

        return $changed;
    }

    private function cleanupTemp(string $zipPath, string $extractDir): void
    {
        if (file_exists($zipPath)) {
            unlink($zipPath);
        }
        if (is_dir($extractDir)) {
            $this->deleteDirectory($extractDir);
        }
    }

    private function deleteDirectory(string $dir): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);
    }
}
