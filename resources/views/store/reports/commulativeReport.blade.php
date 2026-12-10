@extends('layouts.dashboard')

@section('title', 'Cumulative Report')

@section('content')
<style>
    @media print {
        body * { border: none !important; box-shadow: none !important; }
        .table tbody+tbody { border-top: none !important; }
        .no-print { display: none !important; }
        @page { size: A4 landscape; }
    }
</style>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="text-dark">Cumulative Report</h2>
        <div class="no-print">
            <button class="btn btn-sm btn-success" id="exportButton" disabled>Export to Excel (CSV)</button>
            <button class="btn btn-sm btn-primary" id="printButton">Print Report</button>
        </div>
    </div>

    <!-- Date Filter -->
    <div class="form-row align-items-end mb-4 no-print">
        <div class="col-md-3 form-group">
            <label for="start_date">Start Date</label>
            <input type="date" class="form-control" id="start_date">
        </div>
        <div class="col-md-3 form-group">
            <label for="end_date">End Date</label>
            <input type="date" class="form-control" id="end_date">
        </div>
        <div class="col-md-2 form-group">
            <button class="btn btn-success btn-md" id="filterReport">Find</button>
            <button class="btn btn-secondary btn-md ml-1" id="clearFilter">Clear</button>
        </div>
    </div>

    <div id="printArea">
        <!-- Summary Cards -->
        <div class="row mb-3">
            <div class="col-md-4">
                <div class="card text-white bg-primary">
                    <div class="card-body text-center">
                        <h6 class="card-title">Total Sales</h6>
                        <h4 id="totalSalesAmount">0.00</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-danger">
                    <div class="card-body text-center">
                        <h6 class="card-title">Returns (Credit Notes)</h6>
                        <h4 id="totalReturns">0.00</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-dark">
                    <div class="card-body text-center">
                        <h6 class="card-title">Net Sales</h6>
                        <h4 id="netSalesAmount">0.00</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="row mb-1">
            <div class="col-md-4">
                <div class="card text-white bg-success">
                    <div class="card-body text-center">
                        <h6 class="card-title">Cash Payments</h6>
                        <h4 id="cashPayments">0.00</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-warning">
                    <div class="card-body text-center">
                        <h6 class="card-title">Card Payments</h6>
                        <h4 id="cardPayments">0.00</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-white bg-info">
                    <div class="card-body text-center">
                        <h6 class="card-title">Online Payments</h6>
                        <h4 id="onlinePayments">0.00</h4>
                    </div>
                </div>
            </div>
        </div>
        <div class="row my-3">
            <div class="col-md-4">
                <div class="card border-primary">
                    <div class="card-body text-center">
                        <h6 class="card-title text-dark">GST on Sales</h6>
                        <h4 class="text-dark" id="salesGst">0.00</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-danger">
                    <div class="card-body text-center">
                        <h6 class="card-title text-dark">GST on Returns</h6>
                        <h4 class="text-dark" id="returnsGst">0.00</h4>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card border-dark">
                    <div class="card-body text-center">
                        <h6 class="card-title text-dark">Net GST</h6>
                        <h4 class="text-dark" id="netGst">0.00</h4>
                    </div>
                </div>
            </div>
        </div>
        <p class="text-muted small mb-4">
            Total Sales is the value of all bills. Net Sales = Total Sales minus returns made in the period.
            Cash / Card / Online show the money actually collected — the part of a bill paid with a credit note is not included.
            Taxable, CGST, SGST and GST are the figures billed on each invoice; Net GST subtracts the GST on returned items.
        </p>

        <!-- Transactions Table -->
        <div class="table-responsive">
            <table class="table table-bordered text-center">
                <thead class="bg-light">
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Invoice No</th>
                        <th>Type</th>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Payment Type</th>
                        <th>Taxable (₹)</th>
                        <th>CGST (₹)</th>
                        <th>SGST (₹)</th>
                        <th>GST (₹)</th>
                        <th>Amount (₹)</th>
                        <th>Credit Note</th>
                        <th>Returned (₹)</th>
                        <th>Net (₹)</th>
                    </tr>
                </thead>
                <tbody id="transactionBody">
                    <tr><td colspan="15" class="text-center text-muted">Loading...</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    $('#start_date').on('change', function () {
        $('#end_date').attr('min', $(this).val());
        if ($('#end_date').val() && $('#end_date').val() < $(this).val()) {
            $('#end_date').val($(this).val());
        }
    });

    const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // What the table is showing, kept for the export.
    let exportData = { rows: [], from: '', to: '' };

    // One CSV cell. Text starting with = + - @ would be run as a formula by Excel, so it gets a leading quote mark.
    function csvCell(value) {
        let text = String(value == null ? '' : value);
        if (typeof value !== 'number' && /^[=+\-@\t\r]/.test(text)) text = "'" + text;
        return '"' + text.replace(/"/g, '""') + '"';
    }

    function exportCsv() {
        const head = ['Date', 'Invoice No', 'Type', 'Name', 'Phone', 'Payment Type', 'Taxable', 'CGST', 'SGST', 'GST',
            'Amount', 'Credit Notes', 'Returned', 'Returned GST', 'Net'];
        const lines = [head].concat(exportData.rows.map(t => [
            t.date, t.invoiceNo, t.type, t.name || '', t.phone || '', t.payment_type,
            Number(t.taxable_amt), Number(t.cgst), Number(t.sgst), Number(t.gst), Number(t.sales_amount),
            (t.credit_notes || []).map(cn => cn.credit_note_no).join(' '),
            Number(t.returned_amt || 0), Number(t.returned_gst || 0), Number(t.net_amt),
        ]));
        // The BOM makes Excel read the file as UTF-8.
        const blob = new Blob(['\ufeff' + lines.map(row => row.map(csvCell).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' });
        const link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = `sales-report_${exportData.from}_to_${exportData.to}.csv`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(link.href);
    }

    function fetchReport(startDate, endDate) {
        $('#exportButton').prop('disabled', true);
        let url = '/api/cumulative-report';
        if (startDate && endDate) {
            url += `?start_date=${startDate}&end_date=${endDate}`;
        }

        $.ajax({
            url: url,
            method: 'GET',
            success: function (response) {
                if (response.status === 'success') {
                    let data = response.data;

                    $('#totalSalesAmount').text(data.total_sales_amount.toFixed(2));
                    $('#totalReturns').text(data.total_returns.toFixed(2));
                    $('#netSalesAmount').text(data.net_sales_amount.toFixed(2));
                    $('#cashPayments').text(data.cash_payments.toFixed(2));
                    $('#cardPayments').text(data.card_payments.toFixed(2));
                    $('#onlinePayments').text(data.online_payments.toFixed(2));
                    $('#salesGst').text(data.sales_gst.toFixed(2));
                    $('#returnsGst').text(data.returns_gst.toFixed(2));
                    $('#netGst').text(data.net_gst.toFixed(2));

                    exportData = { rows: data.transactions, from: startDate, to: endDate };
                    $('#exportButton').prop('disabled', data.transactions.length === 0);

                    $('#transactionBody').empty();
                    if (data.transactions.length === 0) {
                        $('#transactionBody').append('<tr><td colspan="15" class="text-center">No records found</td></tr>');
                        return;
                    }
                    data.transactions.forEach((t, i) => {
                        const isReturn = t.type === 'Return';
                        const badge = isReturn ? 'danger' : (t.type === 'Customer' ? 'primary' : 'secondary');
                        const returned = Number(t.returned_amt || 0);

                        // Credit notes shown against their bill: returns made on it, and a credit note used to pay it.
                        let notes = [];
                        if (isReturn) {
                            notes.push('Against bill <b>' + esc(t.against_invoice || '-') + '</b>');
                        } else {
                            (t.credit_notes || []).forEach(cn => {
                                notes.push('Return: <b>' + esc(cn.credit_note_no) + '</b> (-₹' + Number(cn.amount).toFixed(2) + ')');
                            });
                            if (t.credit_note_applied) {
                                notes.push('Used: <b>' + esc(t.credit_note_applied) + '</b> (₹' + Number(t.credit_applied_amt || 0).toFixed(2) + ')');
                            }
                        }

                        $('#transactionBody').append(`
                            <tr class="${isReturn ? 'table-danger' : ''}">
                                <td>${i + 1}</td>
                                <td>${esc(t.date)}</td>
                                <td>${esc(t.invoiceNo)}</td>
                                <td><span class="badge badge-${badge}">${esc(t.type)}</span></td>
                                <td>${esc(t.name || '-')}</td>
                                <td>${esc(t.phone || '-')}</td>
                                <td>${esc(t.payment_type)}</td>
                                <td>${isReturn ? '-' : Number(t.taxable_amt).toFixed(2)}</td>
                                <td>${isReturn ? '-' : Number(t.cgst).toFixed(2)}</td>
                                <td>${isReturn ? '-' : Number(t.sgst).toFixed(2)}</td>
                                <td>${isReturn ? '-' : Number(t.gst).toFixed(2)}</td>
                                <td>${isReturn ? '-' : t.sales_amount.toFixed(2)}</td>
                                <td class="text-left small">${notes.length ? notes.join('<br>') : '-'}</td>
                                <td class="text-danger">${returned ? '-' + returned.toFixed(2) : '-'}</td>
                                <td><b>${Number(t.net_amt).toFixed(2)}</b></td>
                            </tr>
                        `);
                    });
                } else {
                    $('#transactionBody').html('<tr><td colspan="15" class="text-center">No data found.</td></tr>');
                }
            },
            error: function () {
                $('#transactionBody').html('<tr><td colspan="15" class="text-center text-danger">Failed to load report.</td></tr>');
            }
        });
    }

        // Default range: first of this month to today (local date, YYYY-MM-DD).
        function localDate(d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
        function setDefaultRange() {
            const now = new Date();
            $('#start_date').val(localDate(new Date(now.getFullYear(), now.getMonth(), 1)));
            $('#end_date').val(localDate(now));
        }

    // Opens on the current month (not every bill ever made); pick other dates and press Find for a different range.
    $(document).ready(function () {
        setDefaultRange();
        fetchReport($('#start_date').val(), $('#end_date').val());

        $('#filterReport').on('click', function () {
            let start = $('#start_date').val();
            let end = $('#end_date').val();
            if (!start || !end) {
                alert('Please select both start and end dates.');
                return;
            }
            fetchReport(start, end);
        });

        // "Clear" goes back to the current month.
        $('#clearFilter').on('click', function () {
            setDefaultRange();
            fetchReport($('#start_date').val(), $('#end_date').val());
        });

        $('#exportButton').on('click', exportCsv);

        $('#printButton').on('click', function () {
            var printContent = `<div style="text-align:center;margin-bottom:20px;"><h2>Cumulative Sales Report</h2></div>${document.getElementById('printArea').innerHTML}`;
            var original = document.body.innerHTML;
            document.body.innerHTML = printContent;
            window.print();
            document.body.innerHTML = original;
            location.reload();
        });
    });
</script>
@endsection
