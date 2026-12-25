@extends('layouts.dashboard')

@section('title', 'Doctor Wise Report')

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
            <h2 class="text-dark">Doctor Wise Report</h2>
        </div>
        <div class="col-6">
            <div style="text-align:right; margin-bottom: 25px !important;">
                <button class="btn btn-sm shadow btn-primary" id="printButton">Print Report</button>
            </div>
        </div>
    </div>

    <div class="container-fluid">
        <div class="row">
            <form id="reportForm" class="d-flex align-items-center justify-content-start col-md-12">
                <div class="col-md-5">
                    <div class="form-group">
                        <label for="doctor_id">Select Doctor</label>
                        <select name="doctor_id" id="doctor_id" class="form-control">
                            <option value="">Loading doctors...</option>
                        </select>
                    </div>
                </div>
                
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="start_date">Start Date</label>
                        <input type="date" class="form-control" id="start_date">
                    </div>
                </div>
                <div class="col-md-2">
                    <div class="form-group">
                        <label for="end_date">End Date</label>
                        <input type="date" class="form-control" id="end_date">
                    </div>
                </div>
                <div class="col-md-2">
                    <button type="button" id="generateReport" class="btn btn-sm btn-success">Generate Report</button>
                </div>
            </form>

            <div class="col-md-12 mt-4" id="chartSection" style="display:none;">
                <div class="row">
                    <div class="col-md-3">
                        <div class="card shadow mb-3" style="border-left: 4px solid #A54217;">
                            <div class="card-body">
                                <div class="text-xs font-weight-bold text-uppercase mb-1" style="color:#A54217;">Patient Count</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800" id="patientCountCard">0</div>
                            </div>
                        </div>
                        <div class="card shadow mb-3" style="border-left: 4px solid #059669;">
                            <div class="card-body">
                                <div class="text-xs font-weight-bold text-uppercase mb-1" style="color:#059669;">Bill Amount</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800" id="billAmountCard">₹0.00</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-9">
                        <div class="card shadow">
                            <div class="card-body">
                                <h6 class="text-dark mb-3">Monthly Trend (Last 6 Months)</h6>
                                <canvas id="doctorTrendChart" height="90"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-12 mt-4" id="reportSection">
                <div class="table-responsive">
                    <div id="printArea">
                        <table class="table text-dark border table-hover text-center" id="reportTable">
                            <thead class="sticky-top bg-light">
                                <tr>
                                    <th>#</th>
                                    <th>Doctor Name</th>
                                    <th>Billing Date</th>
                                    <th>Invoice No</th>
                                    <th>Product Name</th>
                                    <th>HSN Code</th>
                                    <th>Customer Name</th>
                                    <th>Mobile No</th>
                                    <th>Payment Type</th>
                                    <th>Amount</th>
                                </tr>
                            </thead>
                            <tbody id="reportData">
                                <tr>
                                    <td colspan="10" class="text-center">No data available. Please select a doctor and generate the report.</td>
                                </tr>
                            </tbody>
                        </table>
                        <div class="d-flex justify-content-between align-items-center mt-3">
                            <div id="paginationInfo"></div>
                            <nav>
                                <ul class="pagination" id="paginationControls"></ul>
                            </nav>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function () {
        let allData = [];
        let currentPage = 1;
        const recordsPerPage = 15;

        // Default range: first of this month to today (local date, YYYY-MM-DD).
        function localDate(d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
        function setDefaultRange() {
            const now = new Date();
            $('#start_date').val(localDate(new Date(now.getFullYear(), now.getMonth(), 1)));
            $('#end_date').val(localDate(now));
        }

        setDefaultRange();
        $('#start_date').on('change', function () {
            $('#end_date').attr('min', $(this).val());
            if ($('#end_date').val() && $('#end_date').val() < $(this).val()) $('#end_date').val($(this).val());
        });

        $.ajax({
            url: "{{ url('/api/doctor') }}",
            method: 'GET',
            success: function (response) {
                console.log(response);
                
                if (response.status === 'success') {
                    let doctors = response.data;
                    let options = '<option value="">Select Doctor</option>';
                    doctors.forEach(doctor => {
                        options += `<option value="${doctor.id}">${doctor.name}</option>`;
                    });
                    $('#doctor_id').html(options);
                } else {
                    alert('No doctors available.');
                }
            },
            error: function () {
                alert('Failed to load doctors.');
            }
        });

        // Fetch and display report data
        function fetchAndDisplayData() {
            let doctorId = $('#doctor_id').val();
            $.ajax({
                url: "{{ route('doctor.report') }}",
                method: 'GET',
                data: { doctor_name: doctorId, start_date: $('#start_date').val(), end_date: $('#end_date').val() },
                success: function (response) {
                    renderDoctorSummaryCards(response.summary);
                    renderDoctorTrendChart(response.trend);
                    $('#chartSection').show();

                    if (response.status === 'success') {
                        allData = response.data;
                        currentPage = 1;
                        renderPage();
                    } else {
                        allData = [];
                        renderPage();
                        alert('No data found for the selected doctor.');
                    }
                },
                error: function () {
                    alert('An error occurred while fetching the report.');
                }
            });
        }

        // Render current page
        function renderPage() {
            const start = (currentPage - 1) * recordsPerPage;
            const end = start + recordsPerPage;
            const pageData = allData.slice(start, end); // Extract data for the current page
            let html = '';

            pageData.forEach((item, index) => {
                html += `
                    <tr>
                        <td>${start + index + 1}</td>
                        <td>${item.doctor_name}</td>
                        <td>${item.billing_date}</td>
                        <td>${item.invoiceNo}</td>
                        <td>${item.product_name}</td>
                        <td>${item.hsn_code}</td>
                        <td>${item.staff_name ? item.staff_name : item.customer_name}</td>
                        <td>${item.staff_phone ? item.staff_phone : item.customer_phone}</td>
                        <td>${item.paymentType}</td>
                        <td>${item.total_amt}</td>
                    </tr>
                `;
            });

            $('#reportData').html(html);
            updatePaginationControls();
        }

        // Update pagination controls
        function updatePaginationControls() {
            const totalPages = Math.ceil(allData.length / recordsPerPage);
            let paginationControls = '';

            let last = 0;
            for (let i = 1; i <= totalPages; i++) {
                if (!(i === 1 || i === totalPages || Math.abs(i - currentPage) <= 2)) continue;
                if (i - last > 1) paginationControls += '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
                paginationControls += `
                    <li class="page-item ${currentPage === i ? 'active' : ''}">
                        <a class="page-link" href="#" data-page="${i}">${i}</a>
                    </li>
                `;
                last = i;
            }

            $('#paginationControls').html(paginationControls);
            $('#paginationInfo').html(
                `Showing ${Math.min((currentPage - 1) * recordsPerPage + 1, allData.length)} to ${Math.min(currentPage * recordsPerPage, allData.length)} of ${allData.length} records`
            );
        }

        // Handle page navigation
        $(document).on('click', '.page-link', function (e) {
            e.preventDefault();
            const page = parseInt($(this).data('page'));
            if (page && page !== currentPage) {
                currentPage = page;
                renderPage();
            }
        });

        // Fetch report on button click
        $('#generateReport').click(function (e) {
            e.preventDefault();
            if (!$('#doctor_id').val()) {
                alert('Please select a doctor first.');
                return;
            }
            fetchAndDisplayData();
        });

        // Print functionality
        function printReport() {
            let doctorName = $('#doctor_id option:selected').text(); // Get selected doctor name
            let doctorId = $('#doctor_id').val(); // Get selected doctor ID

            if (!doctorId) {
                alert("Please select a doctor to print the report.");
                return;
            }

            let printContent = `
                <div style="text-align: center; margin-bottom: 20px;">
                    <h2>Doctor Wise Sales Report</h2>
                    <h4>${doctorName} - ID: ${doctorId}</h4>
                    <div>${$('#start_date').val()} to ${$('#end_date').val()}</div>
                </div>
                <table class="table text-dark border table-hover text-center">
                    <thead class="sticky-top bg-light">
                        <tr>
                            <th>#</th>
                            <th>Doctor Name</th>
                            <th>Billing Date</th>
                            <th>Invoice No</th>
                            <th>Product Name</th>
                            <th>HSN Code</th>
                            <th>Customer Name</th>
                            <th>Mobile No</th>
                            <th>Payment Type</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody>
            `;

            allData.forEach((item, index) => {
                printContent += `
                    <tr>
                        <td>${index + 1}</td>
                        <td>${item.doctor_name}</td>
                        <td>${item.billing_date}</td>
                        <td>${item.invoiceNo}</td>
                        <td>${item.product_name}</td>
                        <td>${item.hsn_code}</td>
                        <td>${item.staff_name ? item.staff_name : item.customer_name}</td>
                        <td>${item.staff_phone ? item.staff_phone : item.customer_phone}</td>
                        <td>${item.paymentType}</td>
                        <td>${item.total_amt}</td>
                    </tr>
                `;
            });

            printContent += `
                    </tbody>
                </table>
            `;

            let originalContent = document.body.innerHTML;

            document.body.innerHTML = printContent;
            window.print();
            document.body.innerHTML = originalContent;
            location.reload();
        }


        $('#printButton').click(function () {
            if (allData.length > 0) {
                printReport();
            } else {
                alert('No data available to print.');
            }
        });
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
    let doctorTrendChartObj = null;

    function fmtCurrency(val) {
        return '₹' + parseFloat(val || 0).toLocaleString('en-IN', { minimumFractionDigits: 2 });
    }

    function renderDoctorSummaryCards(summary) {
        $('#patientCountCard').text(summary?.patient_count ?? 0);
        $('#billAmountCard').text(fmtCurrency(summary?.bill_amount ?? 0));
    }

    function renderDoctorTrendChart(trend) {
        const labels = (trend || []).map(t => t.month);
        const billAmounts = (trend || []).map(t => t.bill_amount);
        const patientCounts = (trend || []).map(t => t.patient_count);

        if (doctorTrendChartObj) {
            doctorTrendChartObj.destroy();
        }
        const ctx = document.getElementById('doctorTrendChart').getContext('2d');
        doctorTrendChartObj = new Chart(ctx, {
            data: {
                labels: labels,
                datasets: [
                    {
                        type: 'bar',
                        label: 'Bill Amount (₹)',
                        data: billAmounts,
                        backgroundColor: '#A54217',
                        yAxisID: 'y',
                    },
                    {
                        type: 'line',
                        label: 'Patient Count',
                        data: patientCounts,
                        borderColor: '#2563eb',
                        backgroundColor: '#2563eb',
                        yAxisID: 'y1',
                        tension: 0.3,
                    },
                ],
            },
            options: {
                responsive: true,
                interaction: { mode: 'index', intersect: false },
                scales: {
                    y: {
                        type: 'linear',
                        position: 'left',
                        beginAtZero: true,
                        title: { display: true, text: 'Bill Amount (₹)' },
                    },
                    y1: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        grid: { drawOnChartArea: false },
                        ticks: { precision: 0 },
                        title: { display: true, text: 'Patient Count' },
                    },
                },
            },
        });
    }
</script>
@endsection
