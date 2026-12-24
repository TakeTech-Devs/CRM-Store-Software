<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sends this store's bills, credit notes, stock transfers, write-offs and current stock to the
 * shared Admin database.
 *
 * Every store has its own local database, so local ids overlap between stores (and restart if a
 * store's database is replaced). A local id is therefore never sent to Admin. A record is found
 * there by what identifies it everywhere, and Admin gives it its own id:
 *
 *   bill         store_id + invoiceNo + created_at   (invoice numbers alone can repeat)
 *   credit note  credit_note_no, and created_at must agree
 *   transfer     transfer_no,    and created_at must agree
 *   write-off    writeoff_no,    and created_at must agree
 *
 * What to send is decided record by record against what Admin holds — header values and a summary
 * of the lines — never against a "last synced" time, which all stores would share. So anything
 * missing or damaged on Admin is sent again. Admin records are never deleted; only the lines of a
 * record being re-sent are replaced, in the same transaction that writes it.
 *
 * Stock is the exception: it has nothing to match, so the store's rows are replaced as a whole.
 */
class SyncOut
{
    /** Numbers Admin already uses for a different record. Those records are not sent. */
    public array $conflicts = [];

    /** Records Admin refused. The rest are still sent, and these are tried again next time. */
    public array $failed = [];

    public function __construct(private Connection $admin)
    {
    }

    public function run(?string $storeMetaId = null): array
    {
        // Two runs at once (button + logout) would both see a record as missing and add it twice.
        if (!DB::selectOne("SELECT GET_LOCK('rightaid_sync_out', 5) AS locked")->locked) {
            throw new \RuntimeException('Another Sync Out is still running. Please try again in a minute.');
        }

        try {
            // created_at is part of a record's identity, so it must read back the same on every
            // run even if the Admin server's clock setting changes. Admin has always run on UTC.
            $this->admin->statement("SET time_zone = '+00:00'");

            $summary = [];
            $billIds = [];
            $doctorIds = $this->adminDoctorIds();

            foreach (['customer', 'staff'] as $kind) {
                $billIds[$kind] = $this->push(
                    $summary, "{$kind}_billing", "{$kind}_product_billing", 'cb_id', 'totalAmount',
                    key: ['store_id', 'invoiceNo', 'created_at'],
                    compare: ['updated_at', 'doctor_name'],
                    // doctor_name holds a doctor's id, and Admin numbers doctors differently. One Admin
                    // doesn't have becomes 0: better no doctor on the bill than someone else.
                    translate: function (array $bill) use ($doctorIds) {
                        if (ctype_digit((string) ($bill['doctor_name'] ?? ''))) {
                            $bill['doctor_name'] = (string) ($doctorIds[$bill['doctor_name']] ?? 0);
                        }

                        return $bill;
                    },
                );
            }

            // Credit notes point at bills, so those pointers have to become Admin's ids.
            foreach (['customer', 'staff'] as $kind) {
                $this->push(
                    $summary, "credit_note_{$kind}", "credit_note_{$kind}_items", 'credit_note_id', 'totalAmount',
                    key: ['credit_note_no'],
                    compare: ['updated_at', 'source_bill_id', 'redeemed_bill_id'],
                    translate: function (array $note) use ($billIds, $kind) {
                        $note['source_bill_id'] = $billIds[$kind][$note['source_bill_id']] ?? 0;
                        $note['redeemed_bill_id'] = $billIds[$note['redeemed_bill_type'] ?? ''][$note['redeemed_bill_id'] ?? 0] ?? null;

                        return $note;
                    },
                );
            }

            // Only transfers this store sent: incoming ones are copies of another store's record.
            // Once sent, the header belongs to Admin (the receiver marks it received there).
            $this->push(
                $summary, 'stock_transfer', 'stock_transfer_items', 'transfer_id', 'unit_value',
                key: ['transfer_no'],
                compare: [],
                only: fn ($query) => $query->whereIn('from_store_id', DB::table('store')->pluck('id')),
                updateHeader: false,
            );

            // Write-offs are requests Admin reviews: the decision on the header is Admin's.
            $this->push(
                $summary, 'stock_writeoff', 'stock_writeoff_items', 'writeoff_id', 'unit_value',
                key: ['writeoff_no'],
                compare: [],
                only: fn ($query) => $query->whereIn('store_id', DB::table('store')->pluck('id')),
                updateHeader: false,
            );

            $this->pushStock($summary, $storeMetaId);

            return $summary;
        } finally {
            DB::select("SELECT RELEASE_LOCK('rightaid_sync_out')");
        }
    }

    /** Runs one record's upload. Its failure is noted and must not stop the other records. */
    public function attempt(string $label, Closure $send): mixed
    {
        try {
            return $send();
        } catch (QueryException $e) {
            // If the connection itself is gone this throws, which ends the whole run.
            $this->admin->getPdo()->query('SELECT 1');

            $this->failed[] = $label;
            \Log::error("Sync out: {$label} not sent: " . $e->getMessage());

            return null;
        }
    }

    /**
     * What this store has left, as one snapshot: whatever is sold out or gone drops off Admin too.
     * Names are sent, not ids, so Admin shows each item as the store knows it.
     */
    private function pushStock(array &$summary, ?string $storeMetaId): void
    {
        // Admin gets this table from its own update. Until then there is nowhere to send stock.
        if (!$this->admin->getSchemaBuilder()->hasTable('store_stock')) {
            return;
        }

        $storeId = DB::table('store')
            ->when($storeMetaId, fn ($query) => $query->where('store_meta_id', $storeMetaId))
            ->value('id');
        if (!$storeId) {
            return;
        }

        // Admin's clock, so the time shown there doesn't depend on this PC's time zone.
        $now = $this->admin->raw('CURRENT_TIMESTAMP');
        $rows = DB::table('purchase_request as pr')
            ->leftJoin('product as p', 'pr.product_id', '=', 'p.id')
            ->leftJoin('brand as b', 'pr.brand_id', '=', 'b.id')
            ->leftJoin('category as c', 'p.category_id', '=', 'c.id')
            ->leftJoin('sub_category as sc', 'p.sub_category_id', '=', 'sc.id')
            ->leftJoin('pack as pk', 'pr.pack_id', '=', 'pk.id')
            ->leftJoin('price as mrp', 'pr.price_id', '=', 'mrp.id')
            ->groupBy('pr.product_id', 'pr.brand_id', 'pr.pack_id', 'pr.price_id', 'pr.exp_date')
            ->havingRaw('SUM(CAST(pr.qty AS DECIMAL(14,3))) > 0')
            ->selectRaw(
                "COALESCE(MAX(p.product_name), CONCAT('Product ', pr.product_id)) AS product_name, "
                . 'MAX(b.brand_name) AS brand_name, MAX(c.category_name) AS category_name, '
                . 'MAX(sc.sub_category_name) AS sub_category_name, MAX(pk.pack_name) AS pack_name, '
                . 'MAX(mrp.price_name) AS mrp, pr.exp_date, SUM(CAST(pr.qty AS DECIMAL(14,3))) AS qty_left'
            )
            ->get()
            ->map(fn ($row) => (array) $row + ['store_id' => $storeId, 'synced_at' => $now]);

        $sent = $this->attempt('store stock', fn () => $this->admin->transaction(function () use ($storeId, $rows) {
            $this->admin->table('store_stock')->where('store_id', $storeId)->delete();
            foreach ($rows->chunk(500) as $batch) {
                $this->admin->table('store_stock')->insert($batch->values()->all());
            }

            return $rows->count();
        }));

        if ($sent !== null) {
            $summary['store_stock'] = $sent;
            \Log::info("Sync out: pushed {$sent} stock row(s).");
        }
    }

    /**
     * Local doctor id => Admin's id for the same doctor. The two are matched on store and phone,
     * which is unique on both sides and is also how Sync In matches them.
     */
    private function adminDoctorIds(): array
    {
        $identity = fn (object $doctor) => $doctor->store_id . '|' . trim($doctor->phone);
        $remote = $this->admin->table('doctor')->get(['id', 'store_id', 'phone'])->keyBy($identity);

        return DB::table('doctor')->get(['id', 'store_id', 'phone'])
            ->mapWithKeys(fn ($doctor) => [$doctor->id => $remote->get($identity($doctor))?->id])
            ->filter()
            ->all();
    }

    /**
     * Sends every local record of one kind that Admin is missing or holds differently.
     *
     * @param  array  $key      columns that identify a record; Admin rows are fetched by the first
     * @param  array  $compare  header columns that mean "send again" when they differ
     * @return array  local id => Admin id
     */
    private function push(
        array &$summary,
        string $header,
        string $lines,
        string $foreignKey,
        string $amountColumn,
        array $key,
        array $compare,
        ?Closure $translate = null,
        ?Closure $only = null,
        bool $updateHeader = true,
    ): array {
        foreach ([$header, $lines] as $table) {
            if (!Schema::hasTable($table) || !$this->admin->getSchemaBuilder()->hasTable($table)) {
                return [];
            }
        }

        $headerColumns = array_flip($this->admin->getSchemaBuilder()->getColumnListing($header));
        $lineColumns = array_flip($this->admin->getSchemaBuilder()->getColumnListing($lines));
        $local = fn () => $only ? $only(DB::table($header)) : DB::table($header);

        // Admin's copies of what this store may hold, grouped by identity.
        $remote = [];
        foreach ($local()->distinct()->pluck($key[0])->chunk(1000) as $values) {
            $rows = $this->admin->table($header)
                ->where(function ($query) use ($key, $values) {
                    $query->whereIn($key[0], $values->filter(fn ($value) => $value !== null)->values()->all());
                    if ($values->contains(null)) {
                        $query->orWhereNull($key[0]);
                    }
                })
                ->orderBy('id')
                ->get(array_values(array_unique(['id', 'created_at', ...$key, ...$compare])));

            foreach ($rows as $row) {
                $remote[$this->identity($row, $key)][] = $row;
            }
        }

        $remoteLines = $this->lineSummaries(
            $this->admin, $lines, $foreignKey, $amountColumn,
            collect($remote)->flatten(1)->pluck('id')->all()
        );

        $ids = [];
        $sent = 0;
        $sentLines = 0;

        $local()->orderBy('id')->chunk(500, function ($rows) use (
            $header, $lines, $foreignKey, $amountColumn, $key, $compare, $translate, $updateHeader,
            $headerColumns, $lineColumns, $remoteLines, &$remote, &$ids, &$sent, &$sentLines
        ) {
            $localLines = $this->lineSummaries(DB::connection(), $lines, $foreignKey, $amountColumn, $rows->pluck('id')->all());

            foreach ($rows as $row) {
                $identity = $this->identity($row, $key);
                // Paired off in id order, so two local records with one identity stay two on Admin.
                $match = isset($remote[$identity]) ? array_shift($remote[$identity]) : null;

                if ($match && (string) $match->created_at !== (string) $row->created_at) {
                    $this->conflicts[] = $this->label($row, $key);
                    continue;
                }

                $data = array_intersect_key($translate ? $translate((array) $row) : (array) $row, $headerColumns);
                unset($data['id']);

                $changed = !$match
                    || ($localLines[$row->id] ?? '') !== ($remoteLines[$match->id] ?? '')
                    || collect($compare)->contains(fn ($column) => (string) ($data[$column] ?? '') !== (string) $match->$column);

                if (!$changed) {
                    $ids[$row->id] = $match->id;
                    continue;
                }

                $items = DB::table($lines)->where($foreignKey, $row->id)->orderBy('id')->get();

                $adminId = $this->attempt($this->label($row, $key), fn () => $this->admin->transaction(function () use (
                    $header, $lines, $foreignKey, $updateHeader, $lineColumns, $row, $data, $match, $items
                ) {
                    $adminId = $match?->id;

                    if ($adminId === null) {
                        $adminId = $this->admin->table($header)->insertGetId($data);
                    } elseif ($updateHeader) {
                        $this->admin->table($header)->where('id', $adminId)->update($data);
                    }

                    $payload = $items->map(function ($item) use ($foreignKey, $lineColumns, $row, $adminId) {
                        $line = array_intersect_key((array) $item, $lineColumns);
                        unset($line['id']);
                        $line[$foreignKey] = $adminId;
                        if (isset($lineColumns['store_id'])) {
                            $line['store_id'] = $row->store_id;
                        }

                        return $line;
                    });

                    $this->admin->table($lines)->where($foreignKey, $adminId)->delete();
                    foreach ($payload->chunk(200) as $batch) {
                        $this->admin->table($lines)->insert($batch->values()->all());
                    }

                    return $adminId;
                }));

                // A record Admin already had keeps its id even if re-sending it failed.
                if ($adminId === null) {
                    if ($match) {
                        $ids[$row->id] = $match->id;
                    }
                    continue;
                }

                $ids[$row->id] = $adminId;
                $sent++;
                $sentLines += $items->count();
            }
        });

        $summary[$header] = $sent;
        $summary[$lines] = $sentLines;
        \Log::info("Sync out: pushed {$sent} {$header} record(s), {$sentLines} line(s).");

        return $ids;
    }

    /** The number the store knows a record by, for messages: a bill's invoice number. */
    private function label(object $row, array $key): string
    {
        return (string) ($row->invoiceNo ?? $row->{$key[0]});
    }

    private function identity(object $row, array $key): string
    {
        return implode('|', array_map(fn ($column) => (string) $row->$column, $key));
    }

    /**
     * One short description of each record's lines, built the same way on both databases.
     * A line that is missing, extra, changed or left over from another bill changes it.
     */
    private function lineSummaries(Connection $db, string $lines, string $foreignKey, string $amountColumn, array $ids): array
    {
        $summaries = [];

        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = $db->table($lines)
                ->whereIn($foreignKey, $chunk)
                ->groupBy($foreignKey)
                ->selectRaw(
                    "{$foreignKey} AS parent, COUNT(*) AS n, SUM(CAST(qty AS DECIMAL(14,3))) AS qty, "
                    . "SUM(CAST({$amountColumn} AS DECIMAL(14,2))) AS amount, MIN(created_at) AS first_at, MAX(created_at) AS last_at"
                )
                ->get();

            foreach ($rows as $row) {
                $summaries[$row->parent] = implode('|', [$row->n, (float) $row->qty, (float) $row->amount, $row->first_at, $row->last_at]);
            }
        }

        return $summaries;
    }
}
