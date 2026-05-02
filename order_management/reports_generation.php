<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports Generation - Mahinzo</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            background: #f5f5f5;
            color: #333;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1400px;
            margin: 0 auto;
        }

        .header h1 {
            font-size: 28px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .header p {
            opacity: 0.95;
            font-size: 14px;
        }

        .back-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            padding: 12px 24px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }

        .back-btn:hover {
            background: rgba(255,255,255,0.3);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px;
        }

        .report-types {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .report-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border-left: 4px solid #667eea;
            cursor: pointer;
            transition: all 0.3s;
        }

        .report-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.12);
        }

        .report-card.daily { border-left-color: #10b981; }
        .report-card.monthly { border-left-color: #667eea; }
        .report-card.tax { border-left-color: #f59e0b; }
        .report-card.custom { border-left-color: #8b5cf6; }

        .report-card h3 {
            font-size: 20px;
            margin-bottom: 10px;
            color: #111827;
        }

        .report-card p {
            font-size: 14px;
            color: #666;
            margin-bottom: 15px;
        }

        .report-card .btn-group {
            display: flex;
            gap: 10px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-warning {
            background: #f59e0b;
            color: white;
        }

        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        .content-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .section-title {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 20px;
            color: #111827;
        }

        .filter-group {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            font-size: 13px;
            font-weight: 500;
            color: #555;
            margin-bottom: 5px;
        }

        .form-group input,
        .form-group select {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            overflow-y: auto;
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 600px;
            width: 90%;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }

        .modal-header h2 {
            font-size: 20px;
            color: #111827;
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #9ca3af;
        }

        .close-modal:hover {
            color: #374151;
        }

        .report-preview {
            background: #f9fafb;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .report-stat {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e5e7eb;
        }

        .report-stat:last-child {
            border-bottom: none;
        }

        .stat-label {
            font-weight: 500;
            color: #6b7280;
        }

        .stat-value {
            font-weight: 600;
            color: #111827;
        }

        .alert {
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        thead th {
            background: #f9fafb;
            padding: 12px;
            text-align: left;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }

        tbody td {
            padding: 12px;
            border-bottom: 1px solid #f3f4f6;
            font-size: 14px;
        }

        tbody tr:hover {
            background: #f9fafb;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>📈 Reports Generation</h1>
                <p>Generate comprehensive reports - Sales, revenue, tax & custom analytics</p>
            </div>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <div id="alert-container"></div>

        <!-- Report Types -->
        <div class="report-types">
            <div class="report-card daily">
                <h3>📅 Daily Sales Report</h3>
                <p>Complete breakdown of today's sales, orders, and revenue</p>
                <div class="btn-group">
                    <button class="btn btn-primary" onclick="openReportModal('daily')">Generate Report</button>
                    <button class="btn btn-success" onclick="quickExport('daily', 'excel')">📥 Excel</button>
                    <button class="btn btn-warning" onclick="quickExport('daily', 'pdf')">📄 PDF</button>
                </div>
            </div>

            <div class="report-card monthly">
                <h3>📊 Monthly Revenue Report</h3>
                <p>Month-wise analysis with trends, comparisons & insights</p>
                <div class="btn-group">
                    <button class="btn btn-primary" onclick="openReportModal('monthly')">Generate Report</button>
                    <button class="btn btn-success" onclick="quickExport('monthly', 'excel')">📥 Excel</button>
                    <button class="btn btn-warning" onclick="quickExport('monthly', 'pdf')">📄 PDF</button>
                </div>
            </div>

            <div class="report-card tax">
                <h3>💰 GST Tax Report</h3>
                <p>Tax summaries, CGST/SGST breakdown, compliance reports</p>
                <div class="btn-group">
                    <button class="btn btn-primary" onclick="openReportModal('tax')">Generate Report</button>
                    <button class="btn btn-success" onclick="quickExport('tax', 'excel')">📥 Excel</button>
                    <button class="btn btn-warning" onclick="quickExport('tax', 'pdf')">📄 PDF</button>
                </div>
            </div>

            <div class="report-card custom">
                <h3>🔧 Custom Report</h3>
                <p>Build custom reports with date range & specific parameters</p>
                <div class="btn-group">
                    <button class="btn btn-primary" onclick="openReportModal('custom')">Configure & Generate</button>
                </div>
            </div>
        </div>

        <!-- Recent Reports -->
        <div class="content-box">
            <h3 class="section-title">📋 Recent Reports</h3>
            <table>
                <thead>
                    <tr>
                        <th>Report Type</th>
                        <th>Period</th>
                        <th>Generated At</th>
                        <th>Format</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="recent-reports">
                    <tr>
                        <td colspan="5" style="text-align: center; color: #9ca3af;">No recent reports. Generate your first report above.</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Report Modal -->
    <div id="reportModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modal-title">Generate Report</h2>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            
            <div id="modal-body">
                <div class="filter-group">
                    <div class="form-group">
                        <label>Report Type</label>
                        <select id="report-type" disabled>
                            <option value="daily">Daily Sales Report</option>
                            <option value="monthly">Monthly Revenue Report</option>
                            <option value="tax">GST Tax Report</option>
                            <option value="custom">Custom Report</option>
                        </select>
                    </div>
                    <div class="form-group" id="date-from-group">
                        <label>From Date</label>
                        <input type="date" id="date-from">
                    </div>
                    <div class="form-group" id="date-to-group">
                        <label>To Date</label>
                        <input type="date" id="date-to">
                    </div>
                </div>

                <div class="form-group" id="custom-options" style="display: none;">
                    <label>Include Sections</label>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 10px;">
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="sections" value="orders" checked> Orders Summary
                        </label>
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="sections" value="revenue" checked> Revenue Details
                        </label>
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="sections" value="payments" checked> Payment Methods
                        </label>
                        <label style="display: flex; align-items: center; gap: 8px;">
                            <input type="checkbox" name="sections" value="products" checked> Product Analysis
                        </label>
                    </div>
                </div>

                <div class="report-preview" id="report-preview" style="display: none;">
                    <h4 style="margin-bottom: 15px; color: #667eea;">Report Preview</h4>
                    <div id="preview-content"></div>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button class="btn btn-primary" onclick="generateReport()">📊 Generate & Preview</button>
                    <button class="btn btn-success" onclick="exportReport('excel')">📥 Export Excel</button>
                    <button class="btn btn-warning" onclick="exportReport('pdf')">📄 Export PDF</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        let currentReportType = '';
        let currentReportData = null;

        document.addEventListener('DOMContentLoaded', function() {
            const today = new Date();
            document.getElementById('date-to').valueAsDate = today;
            document.getElementById('date-from').valueAsDate = today;
        });

        function openReportModal(type) {
            currentReportType = type;
            document.getElementById('report-type').value = type;
            document.getElementById('reportModal').classList.add('active');
            
            const titles = {
                'daily': 'Daily Sales Report',
                'monthly': 'Monthly Revenue Report',
                'tax': 'GST Tax Report',
                'custom': 'Custom Report'
            };
            
            document.getElementById('modal-title').textContent = 'Generate ' + titles[type];
            
            // Set default dates based on type
            const today = new Date();
            const dateFrom = document.getElementById('date-from');
            const dateTo = document.getElementById('date-to');
            
            if (type === 'daily') {
                dateFrom.valueAsDate = today;
                dateTo.valueAsDate = today;
                document.getElementById('date-from-group').style.display = 'none';
            } else if (type === 'monthly') {
                const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
                dateFrom.valueAsDate = firstDay;
                dateTo.valueAsDate = today;
                document.getElementById('date-from-group').style.display = 'block';
            } else {
                const weekAgo = new Date(today);
                weekAgo.setDate(weekAgo.getDate() - 7);
                dateFrom.valueAsDate = weekAgo;
                dateTo.valueAsDate = today;
                document.getElementById('date-from-group').style.display = 'block';
            }
            
            document.getElementById('custom-options').style.display = type === 'custom' ? 'block' : 'none';
        }

        async function generateReport() {
            try {
                const type = currentReportType;
                const dateFrom = document.getElementById('date-from').value;
                const dateTo = document.getElementById('date-to').value;
                
                let sections = [];
                if (type === 'custom') {
                    sections = Array.from(document.querySelectorAll('input[name="sections"]:checked'))
                                    .map(cb => cb.value);
                }
                
                const formData = new FormData();
                formData.append('type', type);
                formData.append('date_from', dateFrom);
                formData.append('date_to', dateTo);
                formData.append('sections', JSON.stringify(sections));
                
                const response = await fetch('generate_report.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    currentReportData = data.report;
                    displayReportPreview(data.report);
                    showAlert('Report generated successfully!', 'success');
                } else {
                    showAlert(data.message, 'error');
                }
                
            } catch (error) {
                showAlert('Error generating report: ' + error.message, 'error');
            }
        }

        function displayReportPreview(report) {
            const preview = document.getElementById('report-preview');
            const content = document.getElementById('preview-content');
            
            let html = '';
            
            // Summary stats
            html += '<div class="report-stat"><span class="stat-label">Total Orders:</span><span class="stat-value">' + report.total_orders + '</span></div>';
            html += '<div class="report-stat"><span class="stat-label">Total Revenue:</span><span class="stat-value">₹' + formatNumber(report.total_revenue) + '</span></div>';
            html += '<div class="report-stat"><span class="stat-label">Average Order:</span><span class="stat-value">₹' + formatNumber(report.avg_order) + '</span></div>';
            
            if (report.tax_amount) {
                html += '<div class="report-stat"><span class="stat-label">Total Tax (GST):</span><span class="stat-value">₹' + formatNumber(report.tax_amount) + '</span></div>';
            }
            
            content.innerHTML = html;
            preview.style.display = 'block';
        }

        function exportReport(format) {
            if (!currentReportData) {
                showAlert('Please generate report first', 'error');
                return;
            }
            
            const type = currentReportType;
            const dateFrom = document.getElementById('date-from').value;
            const dateTo = document.getElementById('date-to').value;
            
            const url = `export_report.php?type=${type}&format=${format}&date_from=${dateFrom}&date_to=${dateTo}`;
            window.open(url, '_blank');
            
            showAlert('Report export started. Check your downloads.', 'success');
        }

        function quickExport(type, format) {
            const today = new Date().toISOString().split('T')[0];
            let dateFrom = today;
            let dateTo = today;
            
            if (type === 'monthly') {
                const firstDay = new Date();
                firstDay.setDate(1);
                dateFrom = firstDay.toISOString().split('T')[0];
            }
            
            const url = `export_report.php?type=${type}&format=${format}&date_from=${dateFrom}&date_to=${dateTo}`;
            window.open(url, '_blank');
            
            showAlert('Report export started. Check your downloads.', 'success');
        }

        function closeModal() {
            document.getElementById('reportModal').classList.remove('active');
            document.getElementById('report-preview').style.display = 'none';
            currentReportData = null;
        }

        function formatNumber(num) {
            return parseFloat(num).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        }

        function showAlert(message, type) {
            const alertContainer = document.getElementById('alert-container');
            const alertClass = type === 'success' ? 'alert-success' : 'alert-error';
            
            alertContainer.innerHTML = `
                <div class="alert ${alertClass}">
                    ${message}
                </div>
            `;
            
            setTimeout(() => {
                alertContainer.innerHTML = '';
            }, 5000);
        }

        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                closeModal();
            }
        }
    </script>
</body>
</html>
