<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Your Order - Mahinzo</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 800px;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            color: white;
            margin-bottom: 40px;
        }

        .header h1 {
            font-size: 36px;
            margin-bottom: 10px;
        }

        .header p {
            font-size: 16px;
            opacity: 0.9;
        }

        .tracking-card {
            background: white;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            margin-bottom: 20px;
        }

        .search-form {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .search-input {
            flex: 1;
            padding: 15px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.3s;
        }

        .search-input:focus {
            outline: none;
            border-color: #667eea;
        }

        .search-btn {
            padding: 15px 30px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .search-btn:hover {
            opacity: 0.9;
            transform: translateY(-2px);
        }

        .order-info {
            display: none;
            margin-top: 30px;
        }

        .order-info.active {
            display: block;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .info-box {
            background: #f9fafb;
            padding: 20px;
            border-radius: 10px;
            border-left: 4px solid #667eea;
        }

        .info-label {
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 5px;
        }

        .info-value {
            font-size: 18px;
            font-weight: 600;
            color: #111827;
        }

        .timeline {
            position: relative;
            padding-left: 40px;
            margin-top: 30px;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 15px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: #e5e7eb;
        }

        .timeline-item {
            position: relative;
            margin-bottom: 30px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -32px;
            top: 0;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #e5e7eb;
            border: 3px solid white;
            box-shadow: 0 0 0 2px #e5e7eb;
        }

        .timeline-item.completed::before {
            background: #10b981;
            box-shadow: 0 0 0 2px #10b981;
        }

        .timeline-item.current::before {
            background: #667eea;
            box-shadow: 0 0 0 2px #667eea;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.2); }
        }

        .timeline-content {
            background: #f9fafb;
            padding: 15px;
            border-radius: 8px;
        }

        .timeline-title {
            font-weight: 600;
            color: #111827;
            margin-bottom: 5px;
        }

        .timeline-date {
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 5px;
        }

        .timeline-desc {
            font-size: 14px;
            color: #374151;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .status-pending { background: #fef3c7; color: #92400e; }
        .status-processing { background: #dbeafe; color: #1e40af; }
        .status-shipped { background: #e0e7ff; color: #3730a3; }
        .status-delivered { background: #d1fae5; color: #065f46; }
        .status-cancelled { background: #fee2e2; color: #991b1b; }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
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

        .support-box {
            background: #eff6ff;
            padding: 20px;
            border-radius: 10px;
            margin-top: 30px;
            text-align: center;
        }

        .support-box h3 {
            color: #1e40af;
            margin-bottom: 10px;
        }

        .support-box p {
            color: #3730a3;
            margin-bottom: 15px;
        }

        .support-btn {
            padding: 10px 20px;
            background: #3b82f6;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .support-btn:hover {
            background: #2563eb;
        }

        .shipment-details {
            background: #f0fdfa;
            padding: 20px;
            border-radius: 10px;
            margin-top: 20px;
            border-left: 4px solid #10b981;
        }

        .shipment-details h4 {
            color: #065f46;
            margin-bottom: 15px;
        }

        .shipment-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .shipment-item {
            display: flex;
            flex-direction: column;
        }

        .shipment-label {
            font-size: 12px;
            color: #047857;
            margin-bottom: 3px;
        }

        .shipment-value {
            font-size: 16px;
            font-weight: 600;
            color: #065f46;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📦 Track Your Order</h1>
            <p>Enter your order number, order ID, or email to track your shipment</p>
        </div>

        <div class="tracking-card">
            <form class="search-form" onsubmit="trackOrder(event)">
                <input 
                    type="text" 
                    class="search-input" 
                    id="track-input"
                    placeholder="Enter Order Number (e.g., MHNZ-260302-00001), Order ID, or Email"
                    required
                >
                <button type="submit" class="search-btn">🔍 Track Order</button>
            </form>

            <div id="alert-container"></div>

            <div id="order-info" class="order-info">
                <div class="info-grid">
                    <div class="info-box">
                        <div class="info-label">Order Number</div>
                        <div class="info-value" id="order-number">-</div>
                    </div>
                    <div class="info-box">
                        <div class="info-label">Order Date</div>
                        <div class="info-value" id="order-date">-</div>
                    </div>
                    <div class="info-box">
                        <div class="info-label">Order Status</div>
                        <div class="info-value" id="order-status">-</div>
                    </div>
                    <div class="info-box">
                        <div class="info-label">Total Amount</div>
                        <div class="info-value" id="order-amount">-</div>
                    </div>
                </div>

                <div id="shipment-info"></div>

                <h3 style="margin-bottom: 20px; color: #111827;">📍 Order Timeline</h3>
                <div id="timeline" class="timeline"></div>

                <div class="support-box">
                    <h3>Need Help?</h3>
                    <p>Contact our support team for any queries about your order</p>
                    <a href="mailto:support@mahinzo.com" class="support-btn">📧 Contact Support</a>
                    <a href="tel:+911234567890" class="support-btn" style="margin-left: 10px;">📞 Call Us</a>
                </div>
            </div>
        </div>

        <div style="text-align: center; color: white; margin-top: 30px;">
            <p>&copy; 2026 Mahinzo. All rights reserved.</p>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const params = new URLSearchParams(window.location.search);
            const prefilledQuery = (params.get('query') || params.get('order_id') || '').trim();

            if (prefilledQuery) {
                document.getElementById('track-input').value = prefilledQuery;
                trackOrder();
            }
        });

        async function trackOrder(event) {
            if (event) {
                event.preventDefault();
            }
            
            const input = document.getElementById('track-input').value.trim();
            const alertContainer = document.getElementById('alert-container');
            const orderInfo = document.getElementById('order-info');
            
            if (!input) {
                showAlert('Please enter an order number or email', 'error');
                return;
            }
            
            // Show loading
            orderInfo.classList.remove('active');
            alertContainer.innerHTML = '<div class="loading">🔍 Tracking your order...</div>';
            
            try {
                const response = await fetch('track_order_public.php?query=' + encodeURIComponent(input));
                const data = await response.json();
                
                alertContainer.innerHTML = '';
                
                if (data.success && data.order) {
                    displayOrderInfo(data.order, data.timeline, data.shipment);
                } else {
                    showAlert(data.message || 'Order not found. Please check your order number or email.', 'error');
                }
                
            } catch (error) {
                alertContainer.innerHTML = '';
                showAlert('Error tracking order. Please try again.', 'error');
            }
        }

        function displayOrderInfo(order, timeline, shipment) {
            document.getElementById('order-number').textContent = order.order_number;
            document.getElementById('order-date').textContent = formatDate(order.created_at);
            document.getElementById('order-status').innerHTML = getStatusBadge(order.order_status);
            document.getElementById('order-amount').textContent = '₹' + formatNumber(order.total_amount);
            
            // Shipment info
            const shipmentInfo = document.getElementById('shipment-info');
            if (shipment && shipment.awb_number) {
                shipmentInfo.innerHTML = `
                    <div class="shipment-details">
                        <h4>📦 Shipment Details</h4>
                        <div class="shipment-info">
                            <div class="shipment-item">
                                <span class="shipment-label">AWB Number</span>
                                <span class="shipment-value">${shipment.awb_number}</span>
                            </div>
                            <div class="shipment-item">
                                <span class="shipment-label">Courier Partner</span>
                                <span class="shipment-value">${shipment.courier_partner}</span>
                            </div>
                            <div class="shipment-item">
                                <span class="shipment-label">Current Location</span>
                                <span class="shipment-value">${shipment.current_location || 'In Transit'}</span>
                            </div>
                            <div class="shipment-item">
                                <span class="shipment-label">Est. Delivery</span>
                                <span class="shipment-value">${shipment.estimated_delivery_date ? formatDate(shipment.estimated_delivery_date) : 'TBD'}</span>
                            </div>
                        </div>
                    </div>
                `;
            } else {
                shipmentInfo.innerHTML = '';
            }
            
            // Timeline
            const timelineEl = document.getElementById('timeline');
            if (timeline && timeline.length > 0) {
                timelineEl.innerHTML = timeline.map((item, index) => {
                    const isCompleted = index < timeline.length - 1 || order.order_status === 'delivered';
                    const isCurrent = index === timeline.length - 1 && order.order_status !== 'delivered';
                    const statusClass = isCompleted ? 'completed' : (isCurrent ? 'current' : '');
                    
                    return `
                        <div class="timeline-item ${statusClass}">
                            <div class="timeline-content">
                                <div class="timeline-title">${item.event_details || item.event_type}</div>
                                <div class="timeline-date">${formatDateTime(item.created_at)}</div>
                                ${item.remarks ? `<div class="timeline-desc">${item.remarks}</div>` : ''}
                            </div>
                        </div>
                    `;
                }).join('');
            } else {
                timelineEl.innerHTML = `
                    <div class="timeline-item current">
                        <div class="timeline-content">
                            <div class="timeline-title">Order ${order.order_status}</div>
                            <div class="timeline-date">${formatDateTime(order.created_at)}</div>
                        </div>
                    </div>
                `;
            }
            
            document.getElementById('order-info').classList.add('active');
        }

        function getStatusBadge(status) {
            const statusMap = {
                'pending': 'status-pending',
                'processing': 'status-processing',
                'confirmed': 'status-processing',
                'shipped': 'status-shipped',
                'out_for_delivery': 'status-shipped',
                'delivered': 'status-delivered',
                'cancelled': 'status-cancelled'
            };
            
            const className = statusMap[status] || 'status-pending';
            return `<span class="status-badge ${className}">${status.replace(/_/g, ' ').toUpperCase()}</span>`;
        }

        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            const date = new Date(dateString);
            return date.toLocaleDateString('en-IN', { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric'
            });
        }

        function formatDateTime(dateString) {
            if (!dateString) return 'N/A';
            const date = new Date(dateString);
            return date.toLocaleString('en-IN', { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function formatNumber(num) {
            return parseFloat(num).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        }

        function showAlert(message, type) {
            const alertContainer = document.getElementById('alert-container');
            alertContainer.innerHTML = `
                <div class="alert alert-${type}">
                    ${message}
                </div>
            `;
        }
    </script>
</body>
</html>
