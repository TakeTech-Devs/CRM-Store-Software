@extends('layouts.dashboard')

@section('title', 'Update Log')

@section('content')
@php
    // Add one entry here each time a new version is released. This file
    // travels with every update package (it lives under resources/), so
    // every store ends up with the same changelog after applying an update.
    $changelog = [
        '1.0.0' => [
            'label' => 'Base Version',
            'date'  => null,
            'notes' => ['Initial release.'],
        ],
        '1.0.1' => [
            'label' => 'Version Update',
            'date'  => '2026-07-17',
            'notes' => [
                'Added the self-update mechanism: Check for Update / Apply Update page under My Store > Updates.',
                'Automatic 3-attempt retry on download/extract failure before surfacing an error.',
                'Full update history log recorded for every attempt.',
            ],
        ],
        '1.0.2' => [
            'label' => 'Version Update',
            'date'  => '2026-07-17',
            'notes' => [
                'Fixed inhouse product grouping in billing dropdowns — one product with multiple packs now shows correctly.',
                'Price auto-loads when only one option is available for a product/pack.',
                'Billing Brand dropdown now only shows brands with in-stock, non-expired products.',
            ],
        ],
        '1.0.3' => [
            'label' => 'Version Update',
            'date'  => '2026-07-17',
            'notes' => [
                'Unified bill preview columns (Brand + GST Rate) across customer/staff create and billing list pages.',
                'Customer Name/Mail and Doctor Mail are now optional in the Add modals, defaulting to the phone number when left blank.',
            ],
        ],
        '1.0.4' => [
            'label' => 'Version Update',
            'date'  => '2026-07-18',
            'notes' => [
                'Added the Update Log page (this page) with a per-version accordion and changelog notes.',
                'Fixed the sidebar Updates icon.',
            ],
        ],
        '1.0.5' => [
            'label' => 'Version Update',
            'date'  => '2026-07-18',
            'notes' => [
                'Customer/Staff Billing is now fully keyboard-operable: Phone -> Doctor -> Payment Type -> Brand -> Product -> Pack -> Price -> Qty auto-advances as you go.',
                'New shortcuts on the billing pages: Ctrl+Backspace deletes the current row, Ctrl+C/Ctrl+D (Ctrl+S/Ctrl+D on staff) open Add Customer/Doctor/Staff, Ctrl+Up/Down jumps between rows, Ctrl+Enter submits the bill, and P/R print the receipt while the print preview is open.',
                'Fixed a phantom horizontal scrollbar that could appear whenever a dropdown opened.',
                'Fixed dropdowns not closing properly behind popups, which could leave the wrong field focused.',
                'New global shortcuts: Alt+C and Alt+S jump straight to Create Customer/Staff Billing from anywhere in the app.',
                'Create Stock Transfer now uses the same Brand -> Product -> Pack -> Price selection style as billing, only showing brands currently in stock.',
            ],
        ],
        '1.0.6' => [
            'label' => 'Version Update',
            'date'  => '2026-08-15',
            'notes' => [
                'New Return system: customers and staff can return items from any of their last 3 bills within 30 days, generating a credit note that can later be applied toward a new bill of equal or greater value.',
                'New same-day bill correction: staff can reduce or remove items from a bill on the day it was created, which automatically restores the stock and adjusts the bill total. A bill that has been returned can no longer be edited this way, and a bill that has been edited this way can no longer be returned, to keep stock accurate.',
                'Fixed: doctors added at the store were not reaching the admin database during Sync Out — this now works correctly.',
                'Doctor Wise Report: selecting a doctor and generating the report now also shows a Patient Count card, a Bill Amount card, and a 6-month trend chart.',
                'Bills that were fully corrected down to zero no longer appear in the Sales Report, GST Report, Doctor Report, Analytics page, or the Dashboard\'s recent bills.',
                'Bill printing now correctly fits the 4x7 inch thermal receipt paper.',
                'The sidebar now highlights whichever section you are currently viewing.',
                'Self-update now also applies changes to the app\'s stylesheets, scripts, and images, not just backend code — and fails immediately with a clear message if the server is missing required zip support, instead of retrying silently.',
            ],
        ],
        '1.0.7' => [
            'label' => 'Version Update',
            'date'  => '2026-08-31',
            'notes' => [
                'New Stock Write-off panel: staff can log defective, broken, expired, or other stock loss for any product, which immediately deducts the reported quantity from stock and keeps a full record under Stock Write-off > Write-off History.',
                'Fixed: a first-time update could fail on some stores with a "table already exists" error while setting up the credit note and stock transfer features — this now applies safely no matter which store updates first.',
                'The Price dropdown on Stock Write-off and Stock Transfer now shows one combined quantity per price instead of confusing duplicate entries for the same price, matching how the Stock Report already displays it.',
            ],
        ],
        '1.0.8' => [
            'label' => 'Version Update',
            'date'  => '2026-09-20',
            'notes' => [
                'Stock Write-offs now need admin approval: a new write-off shows as Pending and deducts your stock straight away, then goes to admin on your next Sync Out.',
                'If admin rejects a write-off, the quantity is automatically added back to your stock on your next Sync In, and the write-off shows as Rejected along with the reason.',
                'Write-off History now has a Status column and a status filter, and the detail view shows the decision date and any rejection reason. Write-offs made before this update are marked Approved.',
                'Fixed: when a write-off or stock transfer quantity was taken from more than one batch, admin could see a smaller total quantity than what was actually written off or sent.',
                'Customer Billing and Staff Billing: the search box now finds bills by bill number, phone number, or customer/staff name. It searches all bills, not just the page you are viewing, and the Total Amount follows the matches.',
            ],
        ],
        '1.0.9' => [
            'label' => 'Version Update',
            'date'  => '2026-10-02',
            'notes' => [
                'Fixed: setting up the store database could fail on older MySQL/MariaDB with "Field \'id\' doesn\'t have a default value" or a similar key-length error. The database is now built correctly on those servers too.',
            ],
        ],
        '1.0.10' => [
            'label' => 'Version Update',
            'date'  => '2026-11-19',
            'notes' => [
                'Fixed: the first Sync In on a store with a large catalogue could stop with "Maximum execution time exceeded". Syncing is now much faster and is no longer cut off by the time limit, for both Sync In and Sync Out.',
                'Fixed: checking for or downloading an update could fail with "unable to get local issuer certificate" on PCs whose PHP has no certificate list set up. The app now carries its own, so updates no longer depend on the PC\'s PHP settings.',
                'Fixed: applying an update could be cut off by PHP\'s time limit and leave the update half-applied. Updates now run to completion.',
            ],
        ],
        '1.0.11' => [
            'label' => 'Version Update',
            'date'  => '2026-11-23',
            'notes' => [
                'Automatic Sync In when you log in, and automatic Sync Out when you log out. If Sync Out cannot finish at logout (for example no internet), you are asked whether to log out anyway — nothing is lost, the data goes out on your next Sync Out.',
                'Closing the browser or tab without logging out now shows a warning first. Moving around inside the app does not.',
                'Automatic backups three times a day (after 10:00, 14:00 and 18:00) while the store is open. They are kept for 30 days and appear on the Backup page as auto-backup files. The Backup button now also works reliably on every PC.',
                'Expired Medicine Report: new search box, an Expired / Going to expire soon filter, and a "Show 10/25/50/100 rows" choice. The page list is now short instead of one long row of numbers. Printing follows what you have searched or filtered. Sold-out batches no longer appear as expired.',
                'Stock Report: new search box and "Show rows" choice, with the same short page list.',
                'Fixed: the GST Report counted a bill\'s full amount once for every item on it, so totals were too high. It now adds up the actual item amounts and shows the date.',
                'Fixed: the printed receipt after creating a customer bill showed the doctor\'s number instead of the doctor\'s name.',
                'Fixed: the Doctor Report and GST Report could show no data when the app was opened on a different address or port.',
            ],
        ],
        '1.0.12' => [
            'label' => 'Version Update',
            'date'  => '2026-12-10',
            'notes' => [
                'Much faster with large amounts of data. The database is now indexed when you apply this update (it may take a few seconds), and the billing lists, Stock Report, Expiry Report, dashboard and reports load only what is needed instead of everything at once.',
                'Customer Billing and Staff Billing lists now show 10 bills per page with a short page list, and search runs across all bills, not just the ones on screen.',
                'Create Bill, Stock Transfer and Stock Write-off: after you choose a Brand, only that brand\'s products are loaded.',
                'Sales (Cumulative), GST and Doctor reports now have Start Date and End Date and open on the current month by default. Pick a different range and press Find to see older bills.',
                'Analytics and the dashboard cards now count returns (credit notes) against sales. Analytics charts show the last 6 months.',
                'Sales report: each credit note is shown next to the bill it belongs to, with the returned amount and the net amount. Totals show Total Sales, Returns and Net Sales.',
                'Expiry Report: medicines that expire exactly 30 days from today are now included in "Going to expire soon".',
                'Create Bill pages: the Submit button locks after one click and a "Please wait" screen appears, so a bill can no longer be created twice by clicking again. The same screen now appears whenever a button is waiting on the server.',
                'Billing rows now show the Category of each product (for example Mt Mix in Inhouse products).',
                'Fixed: the Doctor Report could leave the Product Name and HSN Code blank for some bills when a doctor had a very large number of bills.',
                'New "Print 80 mm" button on bills and credit notes for 80 mm thermal rolls. The existing Print and Print TVS RP 45 buttons work as before.',
                'Create Bill: each product row has a new "Audit (%)" box for an audit discount. It is saved for internal records only: it does not change the price and is not printed. You can see it in the View window of the bill.',
                'Sales (Cumulative) report: shows Taxable value, CGST, SGST and GST for each bill, with totals for GST on sales, GST on returns and net GST.',
                'Sales (Cumulative) report: new "Export to Excel (CSV)" button for the dates you have selected.',
            ],
        ],
        '1.0.13' => [
            'label' => 'Version Update',
            'date'  => '2026-12-10',
            'notes' => [
                'GST, Doctor and Stock reports: the HSN Code now shows the actual HSN code instead of an internal list number. Run Sync In once after updating so the HSN list is downloaded.',
            ],
        ],
        '1.0.14' => [
            'label' => 'Version Update',
            'date'  => '2026-12-22',
            'notes' => [
                'The Dashboard now shows a notice, with a View update button, whenever a newer version of the software is available. The notice goes away once the update is applied. It does not slow the app down, and nothing is shown if there is no internet connection.',
            ],
        ],
        '1.0.15' => [
            'label' => 'Version Update',
            'date'  => '2026-12-23',
            'notes' => [
                'IMPORTANT: run Sync In once after this update. It downloads the inhouse price charts needed for the new billing choices.',
                'Customer and Staff billing now have Category and Sub Category after Pack. For inhouse medicines you can choose either: the medicine\'s own category or MT-MIX (Mother Tincture mix). The price follows the chart for what you choose. The medicine\'s own category and sub category are selected for you.',
                'For sealed medicines, Category and Sub Category are shown but cannot be changed.',
                'Fixed: inhouse medicines could show the wrong pack size and category after changes on Admin. Sync In now downloads the full inhouse list every time, so pack, category and price changes made on Admin reach the store.',
                'Inhouse medicines deleted on Admin are no longer offered for billing. Old bills are not changed.',
            ],
        ],
        '1.0.16' => [
            'label' => 'Version Update',
            'date'  => '2026-12-23',
            'notes' => [
                'Update Log now shows the newest version at the top.',
            ],
        ],
        '1.0.18' => [
            'label' => 'Version Update',
            'date'  => '2026-12-26',
            'notes' => [
                'Stock transfers, write-offs and returns now continue their numbers from head office records, so a reset or replaced PC does not use a number again.',
                'Sync In no longer shows a transfer as received, or a write-off as approved or rejected, because of another record with the same number.',
            ],
        ],
        '1.0.17' => [
            'label' => 'Version Update',
            'date'  => '2026-12-24',
            'notes' => [
                'IMPORTANT: run Sync In once after this update.',
                'New in the Brand list: Inhouse MT-MIX. The name (MT-MIX 1, MT-MIX 2 ...) fills itself, all Mother Tincture pack sizes are offered, and you only choose the Sub Category.',
                'Inhouse medicines: Category and Sub Category fill themselves again. Sub Category is chosen only where a pack has more than one.',
                'All inhouse medicines and MT-MIX now carry 5% GST and their HSN code on new bills.',
                'GST is now calculated as included in the price, for every medicine, on new bills. The amount the customer pays is not changed.',
                'The GST report now includes inhouse medicines and MT-MIX.',
                'Sync Out and Logout: bills, returns, stock transfers and write-offs of one store can no longer overwrite or hide those of another.',
                'If something could not be sent, Sync Out now says which record. Everything else is still sent. Please tell head office.',
                'Sync Out now also sends your current stock and the audit discount of each bill item to head office.',
            ],
        ],
    ];
@endphp

<style>
    .version-timeline { list-style: none; padding-left: 0; margin: 0; }
    .version-timeline .v-item {
        border-left: 4px solid #28a745;
        background: #f8f9fa;
        border-radius: 8px;
        margin-bottom: 10px;
        overflow: hidden;
    }
    .version-timeline .v-item.base { border-left-color: #6c757d; background: #eef0f2; }
    .version-timeline .v-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 14px 18px;
        cursor: pointer;
        font-size: 1rem;
    }
    .version-timeline .v-item.base .v-header { cursor: default; font-weight: 700; }
    .version-timeline .v-label { font-weight: 600; }
    .version-timeline .v-done {
        background: #28a745;
        color: #fff;
        padding: 3px 12px;
        border-radius: 12px;
        font-size: 0.8rem;
        font-weight: 600;
        margin-right: 10px;
    }
    .version-timeline .v-date {
        color: #6c757d;
        font-size: 0.85rem;
    }
    .version-timeline .v-notes {
        padding: 0 18px 16px 42px;
        margin: 0;
        font-size: 0.95rem;
        color: #555;
    }
    .version-timeline .v-notes li { margin-bottom: 4px; }
    .version-timeline .v-notes li:last-child { margin-bottom: 0; }
    .version-timeline .v-header .fa-chevron-down { transition: transform .2s ease; }
    .version-timeline .v-header[aria-expanded="true"] .fa-chevron-down { transform: rotate(180deg); }
</style>

<div class="container-fluid">
    <div class="card mb-4">
        <div class="card-body text-center py-5">
            <h2 class="text-success mb-3"><i class="fas fa-check-circle"></i> Update Log</h2>
            <p class="mb-1">If you can see this page, the self-update mechanism successfully copied new files.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-white">
            <h5 class="mb-0">Version History</h5>
        </div>
        <div class="card-body">
            <ul class="version-timeline" id="versionAccordion">
                {{-- Newest first. New entries are still added at the end of $changelog above. --}}
                @foreach (array_reverse($changelog, true) as $version => $entry)
                    @continue($version === '1.0.0')
                    @php $itemId = str_replace('.', '-', $version); @endphp
                    <li class="v-item">
                        <div class="v-header" data-toggle="collapse" data-target="#notes-{{ $itemId }}"
                             aria-expanded="false" aria-controls="notes-{{ $itemId }}">
                            <span class="v-label"><i class="fas fa-code-branch mr-2 text-success"></i>{{ $entry['label'] }}: {{ $version }}</span>
                            <span>
                                @if (!empty($entry['date']))
                                    <span class="v-date mr-2"><i class="far fa-clock mr-1"></i>{{ \Carbon\Carbon::parse($entry['date'])->format('d M Y') }}</span>
                                @endif
                                <span class="v-done">Done</span>
                                <i class="fas fa-chevron-down"></i>
                            </span>
                        </div>
                        <div class="collapse" id="notes-{{ $itemId }}" data-parent="#versionAccordion">
                            <ul class="v-notes">
                                @foreach ($entry['notes'] as $note)
                                    <li>{{ $note }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </li>
                @endforeach
                <li class="v-item base">
                    <div class="v-header">
                        <span><i class="fas fa-flag mr-2"></i>{{ $changelog['1.0.0']['label'] }}</span>
                        <span>1.0.0</span>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</div>

<script>
    $(document).on('shown.bs.collapse hidden.bs.collapse', '.version-timeline .collapse', function () {
        $(this).prev('.v-header').attr('aria-expanded', $(this).hasClass('show'));
    });
</script>
@endsection
