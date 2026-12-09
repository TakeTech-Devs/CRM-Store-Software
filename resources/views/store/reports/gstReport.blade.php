@extends('layouts.dashboard')

@section('title', 'GST Report')

@section('content')
<style>
    @media print {
        body * {
            border: none !important;
            box-shadow: none !important;
        }
        .table tbody+tbody {
            border-top: none !important;
        }
        #printButton {
            display: none;
        }
        @page {
            size: A4 landscape;
        }
    }
</style>
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 col-12">
        <div class="col-6">
            <h2 class="text-dark">GST Report</h2>
        </div>
        <div class="col-6">
            <div style="text-align:right; margin-bottom: 25px !important;">
                <button class="btn btn-sm shadow btn-primary" id="printButton">Print Report</button>
            </div> 
        </div>
    </div>

    <div class="container-fluid">
        <div class="form-row align-items-end mb-2 no-print">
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
            </div>
        </div>
        <div class="row">
            <div class="col-md-12 mt-2" id="reportSection">
                <div class="table-responsive">
                    <div id="printArea">
                        <table class="table text-dark border table-hover text-center" id="reportTable">
                            <thead class="sticky-top bg-light">
                                <tr>
                                    <th>#</th>
                                    <th>Date</th>
                                    <th>HSN Code</th>
                                    <th>Amount(&#8377;)</th>
                                    <th>GST Rate(%)</th>
                                    <th>CGST(%)</th>
                                    <th>SGST(%)</th>
                                    <th>Total GST(&#8377;)</th>
                                </tr>
                            </thead>
                            <tbody id="reportData"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function() {

        // Default range: first of this month to today (local date, YYYY-MM-DD).
        function localDate(d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
        function setDefaultRange() {
            const now = new Date();
            $('#start_date').val(localDate(new Date(now.getFullYear(), now.getMonth(), 1)));
            $('#end_date').val(localDate(now));
        }

        function generateReport() {
            $.ajax({
                url: "{{ url('/api/gst-report') }}",
                method: 'GET',
                data: { start_date: $('#start_date').val(), end_date: $('#end_date').val() },
                success: function(response) {
                    if (response.status === 'success') {
                        let salesData = response.data;
                        let html = '';

                        salesData.forEach((sale, index) => {
                            let sgst = (sale.total_amount * (sale.gst / 100) / 2).toFixed(2)
                            html += `
                                <tr>
                                    <td>${index + 1}</td>
                                    <td>${sale.billing_date}</td>
                                    <td>${sale.hsn_code}</td>
                                    <td>${sale.total_amount}</td>
                                    <td>${sale.gst}</td>
                                    <td>${sale.cgst}</td>
                                    <td>${sale.sgst}</td>
                                    <td>${sale.total_gst}</td>
                                </tr>
                            `;
                        });

                        $('#reportData').html(html || '<tr><td colspan="8" class="text-center text-muted">No bills in this date range.</td></tr>');
                    } else {
                        alert('No data found for the selected month.');
                    }
                },
                error: function() {
                    alert('An error occurred while generating the report.');
                }
            });
        }

        setDefaultRange();
        generateReport();

        $('#start_date').on('change', function () {
            $('#end_date').attr('min', $(this).val());
            if ($('#end_date').val() && $('#end_date').val() < $(this).val()) $('#end_date').val($(this).val());
        });
        $('#filterReport').on('click', function () {
            if (!$('#start_date').val() || !$('#end_date').val()) {
                alert('Please select both start and end dates.');
                return;
            }
            generateReport();
        });

        document.getElementById("printButton").addEventListener("click", function() {
            printModalContent();
        });
    });

    function printModalContent() {
        var printContent = document.getElementById("printArea").innerHTML;
        var originalContent = document.body.innerHTML;

        var storeHeading = `
            <div style="text-align: center;">
                <h2>GST Report</h2>
                <div>${$('#start_date').val()} to ${$('#end_date').val()}</div>
            </div>
        `;

        printContent = storeHeading + printContent;

        printContent = printContent.replace('<button class="btn btn-sm shadow btn-primary" id="printButton">Print</button>', '');

        var modalBackdrop = document.getElementsByClassName("modal-backdrop")[0];
        if (modalBackdrop) {
            modalBackdrop.remove();
        }

        document.body.innerHTML = printContent;

        window.print();

        document.body.innerHTML = originalContent;

        $('#printModal').modal('show');
    }
</script>

@endsection
