<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications Management - Mahinzo</title>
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border-left: 4px solid #667eea;
        }

        .stat-card.sent { border-left-color: #10b981; }
        .stat-card.failed { border-left-color: #ef4444; }
        .stat-card.pending { border-left-color: #f59e0b; }
        .stat-card.total { border-left-color: #667eea; }

        .stat-card h3 {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-card p {
            font-size: 14px;
            color: #666;
        }

        .content-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e5e7eb;
        }

        .tab {
            padding: 12px 24px;
            background: transparent;
            border: none;
            font-size: 14px;
            font-weight: 500;
            color: #6b7280;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }

        .tab.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        .templates-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }

        .template-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 20px;
            transition: all 0.3s;
        }

        .template-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .template-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .template-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }

        .template-icon.email { background: #dbeafe; }
        .template-icon.sms { background: #fef3c7; }
        .template-icon.whatsapp { background: #d1fae5; }

        .template-title {
            font-size: 16px;
            font-weight: 600;
            color: #111827;
        }

        .template-body {
            font-size: 14px;
            color: #6b7280;
            line-height: 1.6;
            margin-bottom: 15px;
        }

        .template-actions {
            display: flex;
            gap: 10px;
        }

        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            background: #667eea;
            color: white;
        }

        .notification-log {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .log-info {
            flex: 1;
        }

        .log-title {
            font-size: 14px;
            font-weight: 600;
            color: #111827;
            margin-bottom: 5px;
        }

        .log-meta {
            font-size: 13px;
            color: #6b7280;
        }

        .badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }

        .badge-sent { background: #d1fae5; color: #065f46; }
        .badge-failed { background: #fee2e2; color: #991b1b; }
        .badge-pending { background: #fef3c7; color: #92400e; }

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

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: #555;
            margin-bottom: 5px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }

        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>🔔 Notifications Management</h1>
                <p>Manage email, SMS & WhatsApp notifications, templates & logs</p>
            </div>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card total">
                <h3 id="total-notifications">0</h3>
                <p>Total Sent</p>
            </div>
            <div class="stat-card sent">
                <h3 id="sent-notifications">0</h3>
                <p>Successfully Sent</p>
            </div>
            <div class="stat-card failed">
                <h3 id="failed-notifications">0</h3>
                <p>Failed</p>
            </div>
            <div class="stat-card pending">
                <h3 id="pending-notifications">0</h3>
                <p>Pending</p>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" onclick="switchTab('templates')">📧 Templates</button>
            <button class="tab" onclick="switchTab('logs')">📊 Notification Logs</button>
            <button class="tab" onclick="switchTab('send')">📤 Send Manual</button>
        </div>

        <!-- Templates Section -->
        <div id="templates-section" class="content-box">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="font-size: 18px;">Notification Templates</h2>
                <button class="btn btn-primary" onclick="openTemplateModal()">+ Add Template</button>
            </div>
            <div id="templates-container" class="templates-grid">
                <div class="loading">Loading templates...</div>
            </div>
        </div>

        <!-- Logs Section -->
        <div id="logs-section" class="content-box" style="display: none;">
            <h2 style="font-size: 18px; margin-bottom: 20px;">Recent Notifications</h2>
            <div id="logs-container">
                <div class="loading">Loading logs...</div>
            </div>
        </div>

        <!-- Send Manual Section -->
        <div id="send-section" class="content-box" style="display: none;">
            <h2 style="font-size: 18px; margin-bottom: 20px;">Send Manual Notification</h2>
            <form onsubmit="sendManualNotification(event)">
                <div class="form-group">
                    <label>Notification Type *</label>
                    <select name="type" required>
                        <option value="">Select Type</option>
                        <option value="email">📧 Email</option>
                        <option value="sms">📱 SMS</option>
                        <option value="whatsapp">💬 WhatsApp</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Recipient *</label>
                    <input type="text" name="recipient" placeholder="Email, Phone or WhatsApp Number" required>
                </div>
                <div class="form-group">
                    <label>Subject / Title *</label>
                    <input type="text" name="subject" placeholder="Notification subject" required>
                </div>
                <div class="form-group">
                    <label>Message *</label>
                    <textarea name="message" placeholder="Notification message..." required></textarea>
                </div>
                <button type="submit" class="btn btn-primary">📤 Send Notification</button>
            </form>
        </div>
    </div>

    <!-- Template Modal -->
    <div id="template-modal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Create Template</h2>
                <button class="close-modal" onclick="closeModal('template-modal')">×</button>
            </div>
            <form onsubmit="saveTemplate(event)">
                <div class="form-group">
                    <label>Template Name *</label>
                    <input type="text" name="name" placeholder="e.g., Order Placed" required>
                </div>
                <div class="form-group">
                    <label>Notification Type *</label>
                    <select name="type" required>
                        <option value="">Select Type</option>
                        <option value="email">Email</option>
                        <option value="sms">SMS</option>
                        <option value="whatsapp">WhatsApp</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Event Trigger *</label>
                    <select name="event" required>
                        <option value="">Select Event</option>
                        <option value="order_placed">Order Placed</option>
                        <option value="order_confirmed">Order Confirmed</option>
                        <option value="order_shipped">Order Shipped</option>
                        <option value="order_delivered">Order Delivered</option>
                        <option value="order_cancelled">Order Cancelled</option>
                        <option value="payment_success">Payment Success</option>
                        <option value="payment_failed">Payment Failed</option>
                        <option value="refund_processed">Refund Processed</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Subject / Title *</label>
                    <input type="text" name="subject" placeholder="Template subject" required>
                </div>
                <div class="form-group">
                    <label>Message Template *</label>
                    <textarea name="message" placeholder="Use variables: {{order_number}}, {{customer_name}}, {{amount}}, {{date}}" required></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Save Template</button>
            </form>
        </div>
    </div>

    <script>
        let currentTab = 'templates';

        document.addEventListener('DOMContentLoaded', function() {
            loadStats();
            loadTemplates();
        });

        async function loadStats() {
            try {
                const response = await fetch('fetch_notification_stats.php');
                const data = await response.json();
                
                if (data.success) {
                    document.getElementById('total-notifications').textContent = data.stats.total;
                    document.getElementById('sent-notifications').textContent = data.stats.sent;
                    document.getElementById('failed-notifications').textContent = data.stats.failed;
                    document.getElementById('pending-notifications').textContent = data.stats.pending;
                }
            } catch (error) {
                console.error('Error loading stats:', error);
            }
        }

        async function loadTemplates() {
            try {
                const response = await fetch('fetch_notification_templates.php');
                const data = await response.json();
                
                const container = document.getElementById('templates-container');
                
                if (data.success && data.templates.length > 0) {
                    container.innerHTML = data.templates.map(template => `
                        <div class="template-card">
                            <div class="template-header">
                                <div class="template-icon ${template.type}">
                                    ${template.type === 'email' ? '📧' : template.type === 'sms' ? '📱' : '💬'}
                                </div>
                                <div>
                                    <div class="template-title">${template.name}</div>
                                    <div style="font-size: 12px; color: #9ca3af;">${template.event.replace('_', ' ').toUpperCase()}</div>
                                </div>
                            </div>
                            <div class="template-body">
                                <strong>Subject:</strong> ${template.subject}<br>
                                <strong>Message:</strong> ${template.message.substring(0, 80)}...
                            </div>
                            <div class="template-actions">
                                <button class="action-btn" onclick="testTemplate(${template.id})">🧪 Test</button>
                                <button class="action-btn" onclick="deleteTemplate(${template.id})">🗑️ Delete</button>
                            </div>
                        </div>
                    `).join('');
                } else {
                    container.innerHTML = `<div style="text-align: center; color: #9ca3af; padding: 40px;">No templates found. Create your first template!</div>`;
                }
            } catch (error) {
                console.error('Error loading templates:', error);
            }
        }

        async function loadLogs() {
            try {
                const response = await fetch('fetch_notification_logs.php');
                const data = await response.json();
                
                const container = document.getElementById('logs-container');
                
                if (data.success && data.logs.length > 0) {
                    container.innerHTML = data.logs.map(log => `
                        <div class="notification-log">
                            <div class="log-info">
                                <div class="log-title">
                                    ${log.type === 'email' ? '📧' : log.type === 'sms' ? '📱' : '💬'}
                                    ${log.subject}
                                </div>
                                <div class="log-meta">
                                    To: ${log.recipient} • ${formatDate(log.created_at)}
                                </div>
                            </div>
                            <span class="badge badge-${log.status}">${log.status.toUpperCase()}</span>
                        </div>
                    `).join('');
                } else {
                    container.innerHTML = `<div style="text-align: center; color: #9ca3af; padding: 40px;">No notification logs found</div>`;
                }
            } catch (error) {
                console.error('Error loading logs:', error);
            }
        }

        function switchTab(tab) {
            currentTab = tab;
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            event.target.classList.add('active');
            
            document.getElementById('templates-section').style.display = tab === 'templates' ? 'block' : 'none';
            document.getElementById('logs-section').style.display = tab === 'logs' ? 'block' : 'none';
            document.getElementById('send-section').style.display = tab === 'send' ? 'block' : 'none';
            
            if (tab === 'logs') loadLogs();
        }

        function openTemplateModal() {
            document.getElementById('template-modal').classList.add('active');
        }

        function closeModal(id) {
            document.getElementById(id).classList.remove('active');
        }

        async function saveTemplate(event) {
            event.preventDefault();
            const formData = new FormData(event.target);
            
            try {
                const response = await fetch('save_notification_template.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    alert('Template saved successfully!');
                    closeModal('template-modal');
                    loadTemplates();
                    event.target.reset();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Error saving template');
            }
        }

        async function sendManualNotification(event) {
            event.preventDefault();
            const formData = new FormData(event.target);
            
            try {
                const response = await fetch('send_manual_notification.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    alert('Notification sent successfully!');
                    event.target.reset();
                    loadStats();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Error sending notification');
            }
        }

        async function testTemplate(id) {
            const email = prompt('Enter test email/phone number:');
            if (!email) return;
            
            try {
                const formData = new FormData();
                formData.append('template_id', id);
                formData.append('recipient', email);
                
                const response = await fetch('test_notification_template.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    alert('Test notification sent successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Error sending test notification');
            }
        }

        async function deleteTemplate(id) {
            if (!confirm('Are you sure you want to delete this template?')) return;
            
            try {
                const formData = new FormData();
                formData.append('template_id', id);
                
                const response = await fetch('delete_notification_template.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    alert('Template deleted successfully!');
                    loadTemplates();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Error deleting template');
            }
        }

        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('en-IN', { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }
    </script>
</body>
</html>
