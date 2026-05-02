<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Interaction Hub - Mahinzo</title>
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

        .search-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 30px;
        }

        .search-box input {
            width: 100%;
            padding: 15px;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 16px;
            font-family: 'Times New Roman', Times, serif;
        }

        .search-box input:focus {
            outline: none;
            border-color: #667eea;
        }

        .customer-profile {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .profile-header {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #e5e7eb;
        }

        .avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 32px;
            font-weight: 700;
        }

        .profile-info h2 {
            font-size: 24px;
            margin-bottom: 5px;
        }

        .profile-info p {
            font-size: 14px;
            color: #6b7280;
        }

        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .action-btn {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 15px 20px;
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            color: #333;
            font-family: 'Times New Roman', Times, serif;
        }

        .action-btn:hover {
            border-color: #667eea;
            background: #f9fafb;
        }

        .action-btn .icon {
            font-size: 24px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-item {
            background: #f9fafb;
            padding: 15px;
            border-radius: 8px;
            text-align: center;
        }

        .stat-value {
            font-size: 24px;
            font-weight: 700;
            color: #667eea;
            margin-bottom: 5px;
        }

        .stat-label {
            font-size: 12px;
            color: #6b7280;
        }

        .content-section {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .section-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #e5e7eb;
        }

        .order-item {
            padding: 15px;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .order-info h4 {
            font-size: 14px;
            margin-bottom: 5px;
        }

        .order-info p {
            font-size: 12px;
            color: #6b7280;
        }

        .order-status {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .order-status.delivered { background: #d1fae5; color: #065f46; }
        .order-status.pending { background: #fef3c7; color: #92400e; }
        .order-status.cancelled { background: #fee2e2; color: #991b1b; }

        .communication-log {
            max-height: 400px;
            overflow-y: auto;
        }

        .log-item {
            padding: 15px;
            background: #f9fafb;
            border-radius: 8px;
            margin-bottom: 10px;
        }

        .log-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .log-type {
            font-weight: 600;
            color: #667eea;
        }

        .log-date {
            font-size: 12px;
            color: #9ca3af;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #9ca3af;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>📞 Customer Interaction Hub</h1>
                <p>Direct communication center - Call, email, WhatsApp, order history & notes</p>
            </div>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <!-- Search Customer -->
        <div class="search-box">
            <input type="text" id="customer-search" placeholder="Search by customer name, phone, email or order number..." onkeyup="searchCustomer(event)">
        </div>

        <!-- Customer Profile -->
        <div id="customer-profile" style="display: none;">
            <div class="customer-profile">
                <div class="profile-header">
                    <div class="avatar" id="customer-avatar">A</div>
                    <div class="profile-info">
                        <h2 id="customer-name">Customer Name</h2>
                        <p id="customer-details">customer@email.com • +91 1234567890</p>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="quick-actions">
                    <a href="#" class="action-btn" id="call-btn" onclick="initiateCall()">
                        <span class="icon">📞</span>
                        <span>Call Customer</span>
                    </a>
                    <a href="#" class="action-btn" id="whatsapp-btn">
                        <span class="icon">💬</span>
                        <span>WhatsApp Chat</span>
                    </a>
                    <a href="#" class="action-btn" id="email-btn" onclick="composeEmail()">
                        <span class="icon">📧</span>
                        <span>Send Email</span>
                    </a>
                    <a href="#" class="action-btn" onclick="sendSMS()">
                        <span class="icon">📱</span>
                        <span>Send SMS</span>
                    </a>
                </div>

                <!-- Customer Stats -->
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-value" id="total-orders">0</div>
                        <div class="stat-label">Total Orders</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value" id="total-spent">₹0</div>
                        <div class="stat-label">Total Spent</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value" id="avg-order-value">₹0</div>
                        <div class="stat-label">Avg Order Value</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value" id="customer-since">N/A</div>
                        <div class="stat-label">Customer Since</div>
                    </div>
                </div>
            </div>

            <!-- Order History -->
            <div class="content-section">
                <h3 class="section-title">📦 Order History</h3>
                <div id="order-history">
                    <div class="empty-state">Loading orders...</div>
                </div>
            </div>

            <!-- Communication Log -->
            <div class="content-section">
                <h3 class="section-title">📋 Communication Log</h3>
                <div class="communication-log" id="communication-log">
                    <div class="empty-state">No communication history yet</div>
                </div>
            </div>
        </div>

        <!-- Initial State -->
        <div id="initial-state" class="empty-state" style="background: white; padding: 100px 20px; border-radius: 10px;">
            <h3>🔍 Search for a customer to begin</h3>
            <p>Enter customer name, phone, email or order number in the search box above</p>
        </div>
    </div>

    <script>
        let currentCustomer = null;

        function searchCustomer(event) {
            if (event.key === 'Enter') {
                const query = document.getElementById('customer-search').value;
                if (query.length > 2) {
                    loadCustomerData(query);
                }
            }
        }

        async function loadCustomerData(query) {
            try {
                const response = await fetch(`fetch_customer_data.php?query=${encodeURIComponent(query)}`);
                const data = await response.json();
                
                if (data.success) {
                    currentCustomer = data.customer;
                    displayCustomerProfile(data);
                    document.getElementById('initial-state').style.display = 'none';
                    document.getElementById('customer-profile').style.display = 'block';
                } else {
                    alert('Customer not found');
                }
            } catch (error) {
                console.error('Error loading customer:', error);
            }
        }

        function displayCustomerProfile(data) {
            const customer = data.customer;
            
            // Profile
            document.getElementById('customer-avatar').textContent = customer.customer_name.charAt(0);
            document.getElementById('customer-name').textContent = customer.customer_name;
            document.getElementById('customer-details').textContent = 
                `${customer.customer_email} • ${customer.customer_phone}`;
            
            // Update action buttons
            document.getElementById('call-btn').href = `tel:${customer.customer_phone}`;
            document.getElementById('whatsapp-btn').href = 
                `https://wa.me/${customer.customer_phone.replace(/[^0-9]/g, '')}`;
            document.getElementById('email-btn').href = `mailto:${customer.customer_email}`;
            
            // Stats
            document.getElementById('total-orders').textContent = data.stats.total_orders;
            document.getElementById('total-spent').textContent = 
                '₹' + parseFloat(data.stats.total_spent).toLocaleString('en-IN');
            document.getElementById('avg-order-value').textContent = 
                '₹' + parseFloat(data.stats.avg_order_value).toLocaleString('en-IN');
            document.getElementById('customer-since').textContent = 
                new Date(data.stats.first_order_date).toLocaleDateString('en-IN', { year: 'numeric', month: 'short' });
            
            // Order History
            const orderHistory = document.getElementById('order-history');
            if (data.orders.length > 0) {
                orderHistory.innerHTML = data.orders.map(order => `
                    <div class="order-item">
                        <div class="order-info">
                            <h4>Order #${order.order_number}</h4>
                            <p>₹${parseFloat(order.total_amount).toLocaleString('en-IN')} • ${formatDate(order.created_at)}</p>
                        </div>
                        <span class="order-status ${order.order_status}">${order.order_status.toUpperCase()}</span>
                    </div>
                `).join('');
            } else {
                orderHistory.innerHTML = '<div class="empty-state">No orders found</div>';
            }
            
            // Communication Log
            const commLog = document.getElementById('communication-log');
            if (data.communications && data.communications.length > 0) {
                commLog.innerHTML = data.communications.map(log => `
                    <div class="log-item">
                        <div class="log-header">
                            <span class="log-type">${log.type}</span>
                            <span class="log-date">${formatDate(log.created_at)}</span>
                        </div>
                        <div>${log.message}</div>
                    </div>
                `).join('');
            }
        }

        function initiateCall() {
            logCommunication('Call', 'Initiated phone call with customer');
        }

        function composeEmail() {
            logCommunication('Email', 'Sent email to customer');
        }

        function sendSMS() {
            alert('SMS feature - Configure SMS gateway (Twilio/MSG91)');
            logCommunication('SMS', 'Sent SMS to customer');
        }

        async function logCommunication(type, message) {
            if (!currentCustomer) return;
            
            try {
                const formData = new FormData();
                formData.append('customer_email', currentCustomer.customer_email);
                formData.append('type', type);
                formData.append('message', message);
                
                await fetch('log_communication.php', {
                    method: 'POST',
                    body: formData
                });
            } catch (error) {
                console.error('Error logging communication:', error);
            }
        }

        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('en-IN', { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric'
            });
        }
    </script>
</body>
</html>
