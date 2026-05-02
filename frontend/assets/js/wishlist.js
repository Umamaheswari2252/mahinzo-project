/* =========================================================
   MAHINZO WISHLIST FUNCTIONALITY
   Heart icon toggle for adding/removing items from wishlist
========================================================= */

// ==================== WISHLIST FUNCTIONALITY ====================

function resolveWishlistVariantId(heartBtn, explicitVariantId) {
    const directVariantId = parseInt(explicitVariantId || heartBtn?.dataset?.variantId || '', 10);
    if (directVariantId > 0) {
        return directVariantId;
    }

    const parentVariantId = parseInt(heartBtn?.closest('[data-current-variant-id]')?.dataset?.currentVariantId || '', 10);
    if (parentVariantId > 0) {
        return parentVariantId;
    }

    const selectedVariantInput = document.querySelector('input[name="variant_id"]:checked');
    const selectedVariantId = parseInt(selectedVariantInput?.value || '', 10);
    return selectedVariantId > 0 ? selectedVariantId : 0;
}

window.toggleWishlist = function(productMasterId, heartBtn, explicitVariantId) {
    if (!productMasterId) {
        console.error('Invalid product master ID');
        return;
    }
    
    // Check if user is logged in
    if (!document.querySelector('.user-menu')) {
    showLoginPopup();
    return;
}
    
    const heartIcon = heartBtn.querySelector('i');
    const isCurrentlyWishlisted = heartBtn.classList.contains('is-wishlisted');
    const action = isCurrentlyWishlisted ? 'remove' : 'add';
    const variantId = resolveWishlistVariantId(heartBtn, explicitVariantId);
    
    // Optimistic UI update
    if (action === 'add') {
        heartBtn.classList.add('is-wishlisted');
        heartIcon.classList.remove('fa-regular');
        heartIcon.classList.add('fa-solid');
    } else {
        heartBtn.classList.remove('is-wishlisted');
        heartIcon.classList.remove('fa-solid');
        heartIcon.classList.add('fa-regular');
    }
    
    // Send request
    fetch(BASE_CONFIG.ajax('wishlist_actions.php'), {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `action=${action}&product_master_id=${productMasterId}` + (variantId > 0 ? `&variant_id=${variantId}` : '')
    })
    .then(r => r.json())
    .then(d => {
        if (!d.ok) {
            // Revert UI on error
            if (action === 'add') {
                heartBtn.classList.remove('is-wishlisted');
                heartIcon.classList.remove('fa-solid');
                heartIcon.classList.add('fa-regular');
            } else {
                heartBtn.classList.add('is-wishlisted');
                heartIcon.classList.remove('fa-regular');
                heartIcon.classList.add('fa-solid');
            }
            console.error('Wishlist error:', d.error);
        }
    })
    .catch(err => {
        console.error('Wishlist network error:', err);
        // Revert UI on error
        if (action === 'add') {
            heartBtn.classList.remove('is-wishlisted');
            heartIcon.classList.remove('fa-solid');
            heartIcon.classList.add('fa-regular');
        } else {
            heartBtn.classList.add('is-wishlisted');
            heartIcon.classList.remove('fa-regular');
            heartIcon.classList.add('fa-solid');
        }
    });
};

function loadWishlistStates() {
    const heartButtons = document.querySelectorAll('.wishlist-heart[data-pmid]');
    const productIds = Array.from(heartButtons).map(btn => btn.dataset.pmid).filter(Boolean);
    
    if (productIds.length === 0) return;
    
    // Check wishlist status for all visible products
    productIds.forEach(pmid => {
        fetch(BASE_CONFIG.ajax('wishlist_actions.php'), {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: `action=check&product_master_id=${pmid}`
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok && d.in_wishlist) {
                const heartBtn = document.querySelector(`[data-pmid="${pmid}"]`);
                const heartIcon = heartBtn?.querySelector('i');
                if (heartBtn && heartIcon) {
                    heartBtn.classList.add('is-wishlisted');
                    heartIcon.classList.remove('fa-regular');
                    heartIcon.classList.add('fa-solid');
                }
            }
        })
        .catch(err => console.error('Error loading wishlist state:', err));
    });
}

// Auto-load wishlist states when page loads
document.addEventListener('DOMContentLoaded', function() {
    if (document.querySelector('.user-menu')) {
        setTimeout(() => loadWishlistStates(), 800);
    }
});
function showLoginPopup() {

    // Prevent multiple popups
    if (document.getElementById('loginPopupOverlay')) return;

    const popupHTML = `
        <div id="loginPopupOverlay" onclick="closeLoginPopup()" style="
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        ">
            <div style="
                background: #fff;
                padding: 30px;
                border-radius: 14px;
                width: 90%;
                max-width: 380px;
                text-align: center;
                animation: fadeInUp 0.3s ease;
                @keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(20px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}
            ">
                <div style="font-size: 40px; margin-bottom: 10px;">❤️</div>
                <h2 style="margin-bottom: 10px;">Login Required</h2>
                <p style="color:#6B7280; font-size:14px; margin-bottom:20px;">
                    Please login to save items to your wishlist
                </p>

                <button onclick="goToLogin()" style="
                    background: #8B5CF6;
                    color: white;
                    border: none;
                    padding: 12px;
                    width: 100%;
                    border-radius: 8px;
                    font-weight: 600;
                    cursor: pointer;
                    margin-bottom:10px;
                ">
                    Login Now
                </button>

                <button onclick="closeLoginPopup()" style="
                    background: #F3F4F6;
                    border: none;
                    padding: 10px;
                    width: 100%;
                    border-radius: 8px;
                    cursor: pointer;
                ">
                    Cancel
                </button>
            </div>
        </div>
    `;

    document.body.insertAdjacentHTML('beforeend', popupHTML);
}
function closeLoginPopup() {
    document.getElementById('loginPopupOverlay')?.remove();
}

function goToLogin() {
    window.location.href = BASE_CONFIG.url('login.php');
}
