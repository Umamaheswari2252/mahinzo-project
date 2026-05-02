<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reviews & Feedback Management - Mahinzo</title>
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

        .stat-card.stars { border-left-color: #f59e0b; }
        .stat-card.reviews { border-left-color: #667eea; }
        .stat-card.pending { border-left-color: #ef4444; }
        .stat-card.approved { border-left-color: #10b981; }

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

        .filters-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .filter-group label {
            font-size: 13px;
            font-weight: 500;
            color: #555;
            margin-bottom: 5px;
            display: block;
        }

        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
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

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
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

        .review-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s;
        }

        .review-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .review-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .review-customer {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .customer-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 20px;
            font-weight: 600;
        }

        .customer-info h4 {
            font-size: 16px;
            color: #111827;
            margin-bottom: 3px;
        }

        .customer-info p {
            font-size: 13px;
            color: #6b7280;
        }

        .stars {
            display: flex;
            gap: 3px;
        }

        .star {
            color: #fbbf24;
            font-size: 18px;
        }

        .star.empty {
            color: #e5e7eb;
        }

        .review-content {
            margin-bottom: 15px;
        }

        .review-text {
            font-size: 14px;
            color: #374151;
            line-height: 1.6;
            margin-bottom: 10px;
        }

        .review-meta {
            display: flex;
            gap: 15px;
            font-size: 13px;
            color: #6b7280;
        }

        .review-actions {
            display: flex;
            gap: 10px;
        }

        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
        }

        .badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }

        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-approved { background: #d1fae5; color: #065f46; }
        .badge-rejected { background: #fee2e2; color: #991b1b; }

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

        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #9ca3af;
        }

        .loading {
            text-align: center;
            padding: 40px;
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
                <h1>⭐ Reviews & Feedback Management</h1>
                <p>Monitor customer reviews, ratings & manage feedback moderation</p>
            </div>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card stars">
                <h3 id="avg-rating">0.0</h3>
                <p>Average Rating</p>
            </div>
            <div class="stat-card reviews">
                <h3 id="total-reviews">0</h3>
                <p>Total Reviews</p>
            </div>
            <div class="stat-card pending">
                <h3 id="pending-reviews">0</h3>
                <p>Pending Moderation</p>
            </div>
            <div class="stat-card approved">
                <h3 id="approved-reviews">0</h3>
                <p>Approved Reviews</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="content-box">
            <div class="filters-section">
                <div class="filter-group">
                    <label>Search</label>
                    <input type="text" id="search-input" placeholder="Customer name, order #...">
                </div>
                <div class="filter-group">
                    <label>Rating Filter</label>
                    <select id="rating-filter">
                        <option value="">All Ratings</option>
                        <option value="5">5 Stars</option>
                        <option value="4">4 Stars</option>
                        <option value="3">3 Stars</option>
                        <option value="2">2 Stars</option>
                        <option value="1">1 Star</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select id="status-filter">
                        <option value="">All Status</option>
                        <option value="pending">Pending</option>
                        <option value="approved">Approved</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
            </div>
            <div style="display: flex; gap: 10px;">
                <button class="btn btn-primary" onclick="loadReviews()">🔍 Apply Filters</button>
                <button class="btn btn-success" onclick="exportReviews()">📥 Export CSV</button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" onclick="switchTab('all')">All Reviews</button>
            <button class="tab" onclick="switchTab('pending')">Pending Moderation</button>
            <button class="tab" onclick="switchTab('approved')">Approved</button>
            <button class="tab" onclick="switchTab('rejected')">Rejected</button>
        </div>

        <!-- Reviews List -->
        <div id="reviews-container">
            <div class="loading">Loading reviews...</div>
        </div>
    </div>

    <script>
        let allReviews = [];
        let currentTab = 'all';

        document.addEventListener('DOMContentLoaded', function() {
            loadReviews();
        });

        async function loadReviews() {
            try {
                const response = await fetch('fetch_reviews.php');
                const data = await response.json();
                
                if (data.success) {
                    allReviews = data.reviews;
                    updateStats(data.stats);
                    renderReviews();
                } else {
                    document.getElementById('reviews-container').innerHTML = `
                        <div class="empty-state">
                            <h3>No reviews available</h3>
                            <p>Reviews will appear here once customers submit feedback</p>
                        </div>
                    `;
                }
            } catch (error) {
                console.error('Error loading reviews:', error);
            }
        }

        function updateStats(stats) {
            document.getElementById('avg-rating').textContent = stats.avg_rating.toFixed(1);
            document.getElementById('total-reviews').textContent = stats.total_reviews;
            document.getElementById('pending-reviews').textContent = stats.pending_reviews;
            document.getElementById('approved-reviews').textContent = stats.approved_reviews;
        }

        function renderReviews() {
            const container = document.getElementById('reviews-container');
            const search = document.getElementById('search-input').value.toLowerCase();
            const rating = document.getElementById('rating-filter').value;
            const status = document.getElementById('status-filter').value;
            
            let filtered = allReviews.filter(review => {
                if (currentTab !== 'all' && review.status !== currentTab) return false;
                if (search && !review.customer_name.toLowerCase().includes(search) && !review.order_number.toLowerCase().includes(search)) return false;
                if (rating && review.rating != rating) return false;
                if (status && review.status !== status) return false;
                return true;
            });
            
            if (filtered.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <h3>No reviews found</h3>
                        <p>Try adjusting your filters</p>
                    </div>
                `;
                return;
            }
            
            container.innerHTML = filtered.map(review => `
                <div class="review-card">
                    <div class="review-header">
                        <div class="review-customer">
                            <div class="customer-avatar">${review.customer_name.charAt(0)}</div>
                            <div class="customer-info">
                                <h4>${review.customer_name}</h4>
                                <p>Order #${review.order_number}</p>
                            </div>
                        </div>
                        <div>
                            <div class="stars">
                                ${generateStars(review.rating)}
                            </div>
                            <span class="badge badge-${review.status}">${review.status.toUpperCase()}</span>
                        </div>
                    </div>
                    <div class="review-content">
                        <div class="review-text">${review.review_text || 'No written review'}</div>
                        <div class="review-meta">
                            <span>📅 ${formatDate(review.created_at)}</span>
                            <span>🚚 Delivery: ${review.delivery_rating}/5</span>
                            <span>📦 Product: ${review.product_rating}/5</span>
                        </div>
                    </div>
                    ${review.status === 'pending' ? `
                        <div class="review-actions">
                            <button class="btn btn-success action-btn" onclick="moderateReview(${review.id}, 'approved')">✓ Approve</button>
                            <button class="btn btn-danger action-btn" onclick="moderateReview(${review.id}, 'rejected')">✗ Reject</button>
                        </div>
                    ` : ''}
                </div>
            `).join('');
        }

        function generateStars(rating) {
            let html = '';
            for (let i = 1; i <= 5; i++) {
                html += `<span class="star ${i <= rating ? '' : 'empty'}">★</span>`;
            }
            return html;
        }

        async function moderateReview(id, status) {
            try {
                const formData = new FormData();
                formData.append('review_id', id);
                formData.append('status', status);
                
                const response = await fetch('moderate_review.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                if (data.success) {
                    alert('Review ' + status + ' successfully!');
                    loadReviews();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Error moderating review');
            }
        }

        function switchTab(tab) {
            currentTab = tab;
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            event.target.classList.add('active');
            renderReviews();
        }

        function exportReviews() {
            window.open('export_reviews.php', '_blank');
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
