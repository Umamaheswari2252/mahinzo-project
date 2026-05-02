/* =========================================================
   MAHINZO FRONTEND - RESPONSIVE JAVASCRIPT
   - Handles responsive behaviors
   - Cart functionality
   - Mobile menu optimizations
========================================================= */

document.addEventListener('DOMContentLoaded', function() {
    
    // ==================== RESPONSIVE UTILITIES ====================
    
    // Detect device type
    function getDeviceType() {
        const width = window.innerWidth;
        if (width < 768) return 'mobile';
        if (width < 1024) return 'tablet';
        if (width < 1440) return 'laptop';
        return 'desktop';
    }
    
    // Update on resize with debounce
    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function() {
            const device = getDeviceType();
            document.body.setAttribute('data-device', device);
            console.log('Device type:', device);
        }, 250);
    });
    
    // Initial detection
    document.body.setAttribute('data-device', getDeviceType());

    // Normalize price labels to remove any garbled prefix
    const priceElements = document.querySelectorAll('.price');
    priceElements.forEach((priceEl) => {
        const rawText = priceEl.textContent || '';
        const numericText = rawText.replace(/[^0-9.]/g, '');
        if (!numericText) return;
        const value = Number.parseFloat(numericText);
        if (Number.isNaN(value)) return;
        priceEl.textContent = `Rs. ${value.toFixed(2)}`;
    });
    
    
    // ==================== IMAGE LAZY LOADING ====================
    
    // Add lazy loading to all product images
    const productImages = document.querySelectorAll('.product-card img');
    
    if ('IntersectionObserver' in window) {
        const imageObserver = new IntersectionObserver((entries, observer) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    const img = entry.target;
                    img.src = img.dataset.src || img.src;
                    img.classList.add('loaded');
                    observer.unobserve(img);
                }
            });
        }, {
            rootMargin: '50px'
        });
        
        productImages.forEach(img => imageObserver.observe(img));
    }

    // ==================== HERO BANNER SLIDER ====================
    if (window.Swiper) {
        const heroSwiperEl = document.querySelector('.hero-swiper');
        if (heroSwiperEl) {
            new Swiper(heroSwiperEl, {
                loop: true,
                slidesPerView: 1,
                autoplay: {
                    delay: 4500,
                    disableOnInteraction: false,
                },
                pagination: {
                    el: '.hero-swiper .swiper-pagination',
                    clickable: true,
                },
                navigation: {
                    nextEl: '.hero-swiper .swiper-button-next',
                    prevEl: '.hero-swiper .swiper-button-prev',
                },
            });
        }
    }
    
    
    // ==================== CATEGORY BAR LAYOUT ====================

    const categoryBar = document.querySelector('.category-bar');
    const categoryBarShell = document.querySelector('.category-bar-shell');
    const scrollLeftBtn = document.querySelector('.category-scroll-btn.left');
    const scrollRightBtn = document.querySelector('.category-scroll-btn.right');
    const categoryItems = categoryBar ? Array.from(categoryBar.querySelectorAll('.category-item')) : [];
    const categoryDropdownItems = categoryItems.filter((item) => item.querySelector('.sub-category-box'));

    if (categoryBar && categoryBarShell && window.innerWidth < 768) {
        categoryBar.style.scrollBehavior = 'smooth';
    }

    if (categoryBar && categoryBarShell && scrollLeftBtn && scrollRightBtn) {
     
        const gapAmount = () => parseFloat(getComputedStyle(categoryBar).gap || '0') || 0;
        const fallbackScrollAmount = () => Math.max(220, Math.floor(categoryBar.clientWidth * 0.6));
        const hasOverflow = () => categoryBar.scrollWidth > categoryBar.clientWidth + 4;
        const getCategoryMove = () => {
            const firstItem = categoryBar.querySelector('.category-item');
            if (!firstItem) {
                return fallbackScrollAmount();
            }

            return firstItem.getBoundingClientRect().width + gapAmount();
        };
        const scrollAmount = () => {
            const itemMove = getCategoryMove();
            if (!Number.isFinite(itemMove) || itemMove <= 0) {
                return fallbackScrollAmount();
            }

            const usableWidth = Math.max(categoryBar.clientWidth - 160, itemMove);
            const steps = Math.max(1, Math.floor(usableWidth / itemMove));
            return steps * itemMove;
        };

        const updateCategoryBarLayout = () => {
            const categoryCount = Math.max(categoryItems.length, 1);
            const fewCategories = categoryItems.length > 0 && categoryItems.length <= 4;
            const overflow = !fewCategories && hasOverflow();

            categoryBar.style.setProperty('--visible-category-count', String(categoryCount));
            categoryBar.classList.toggle('category-bar--few', fewCategories);
            categoryBar.classList.toggle('category-bar--many', !fewCategories);

            if (fewCategories) {
                categoryBar.scrollLeft = 0;
            }

            categoryBarShell.classList.toggle('is-static', !overflow);

            [scrollLeftBtn, scrollRightBtn].forEach((button) => {
                button.hidden = false;
                button.disabled = !overflow;
                button.setAttribute('aria-disabled', String(!overflow));
            });
        };

        const measureDropdownRect = (dropdown) => {
            const computedDisplay = window.getComputedStyle(dropdown).display;
            const inlineDisplay = dropdown.style.display;
            const inlineVisibility = dropdown.style.visibility;

            if (computedDisplay === 'none') {
                dropdown.style.display = 'block';
                dropdown.style.visibility = 'hidden';
            }

            const rect = dropdown.getBoundingClientRect();

            if (computedDisplay === 'none') {
                dropdown.style.display = inlineDisplay;
                dropdown.style.visibility = inlineVisibility;
            }

            return rect;
        };

        const positionCategoryDropdown = (item) => {
            
            if (!item) {
                return;
            }

            const dropdown = item.querySelector('.sub-category-box');
            if (!dropdown) {
                return;
            }

            requestAnimationFrame(() => {
                const trackRect = categoryBar.getBoundingClientRect();
                const itemRect = item.getBoundingClientRect();
                const dropdownRect = measureDropdownRect(dropdown);
                const viewportPadding = 16;
                const dropdownWidth = Math.min(
                    Math.max(dropdownRect.width || 0, 220),
                    window.innerWidth - (viewportPadding * 2)
                );
                const dropdownHeight = Math.max(dropdownRect.height || 0, 140);
                const minLeft = Math.max(viewportPadding, trackRect.left + viewportPadding);
                const maxLeft = Math.min(
                    window.innerWidth - dropdownWidth - viewportPadding,
                    trackRect.right - dropdownWidth - viewportPadding
                );
                

                let left = itemRect.left + (itemRect.width / 2) - (dropdownWidth / 2);
                left = Math.min(Math.max(left, minLeft), Math.max(minLeft, maxLeft));

                let top = itemRect.bottom + 10;
                const maxTop = window.innerHeight - dropdownHeight - viewportPadding;

                if (top > maxTop) {
                    top = Math.max(viewportPadding, Math.min(itemRect.top - dropdownHeight - 10, maxTop));
                }
dropdown.style.position = 'fixed'; // 🔥 important
dropdown.style.left = `${Math.round(left)}px`;
dropdown.style.top = `${Math.round(top)}px`;
dropdown.style.zIndex = '9999';
            });
        };
function activateDropdown(item) {
    if (!item) return;

    // Disable subcategory dropdown on touch/mobile widths 300-600px
    if (window.innerWidth >= 300 && window.innerWidth <= 600) {
        return;
    }

    // 🔥 close all first
    document.querySelectorAll('.sub-category-box').forEach(d => {
        d.classList.remove('active');
    });

    const dropdown = item.querySelector('.sub-category-box');
    if (!dropdown) return;

    // 🔥 SHOW dropdown
    dropdown.classList.add('active');

    activeCategoryDropdown = item;
    positionCategoryDropdown(item);
}
        let activeCategoryDropdown = null;
        let lastHoveredItem = null;
        let isAnimating = false;

function getItemWidth() {
    const item = categoryBar.querySelector('.category-item');
    const gap = parseInt(getComputedStyle(categoryBar).gap || 0);
    return item ? item.offsetWidth + gap : 150;
}

function resetCategoryCarouselState() {
    categoryBar.style.transition = '';
    categoryBar.style.transform = '';
    categoryBarShell.classList.remove('category-carousel-animating');
}

function reopenHoveredCategoryDropdown() {
    if (lastHoveredItem && categoryBar.contains(lastHoveredItem)) {
        activateDropdown(lastHoveredItem);
    }
}

// RIGHT CLICK
scrollRightBtn.addEventListener('click', () => {
    if (isAnimating) return;
    isAnimating = true;
    categoryBarShell.classList.add('category-carousel-animating');

    const move = getItemWidth();
    const first = categoryBar.firstElementChild;

    categoryBar.style.transition = 'transform 0.35s ease';
    categoryBar.style.transform = `translateX(-${move}px)`;

    setTimeout(() => {
        categoryBar.style.transition = 'none';
        categoryBar.appendChild(first);
        categoryBar.style.transform = 'none';
        activeCategoryDropdown = null;

        setTimeout(() => {
            resetCategoryCarouselState();
            reopenHoveredCategoryDropdown();
            isAnimating = false;
        }, 50);
    }, 350);
});

// LEFT CLICK
scrollLeftBtn.addEventListener('click', () => {
    if (isAnimating) return;
    isAnimating = true;
    categoryBarShell.classList.add('category-carousel-animating');

    const move = getItemWidth();
    const last = categoryBar.lastElementChild;

    categoryBar.insertBefore(last, categoryBar.firstElementChild);

    categoryBar.style.transition = 'none';
    categoryBar.style.transform = `translateX(-${move}px)`;

    requestAnimationFrame(() => {
        categoryBar.style.transition = 'transform 0.35s ease';
        categoryBar.style.transform = 'translateX(0)';
        activeCategoryDropdown = null;

        setTimeout(() => {
            resetCategoryCarouselState();
            reopenHoveredCategoryDropdown();
            isAnimating = false;
        }, 350);
    });
});

        const refreshCategoryDropdown = () => {
            if (activeCategoryDropdown) {
                positionCategoryDropdown(activeCategoryDropdown);
            }
        };

       // 🔥 NEW - event delegation (WORKS AFTER DOM MOVE)

categoryBar.addEventListener('mouseover', (e) => {
    const item = e.target.closest('.category-item');
    if (!item || !categoryBar.contains(item)) return;

   lastHoveredItem = item;
activateDropdown(item);
});

categoryBar.addEventListener('mouseout', (e) => {
    const related = e.relatedTarget;
    if (!related || !categoryBar.contains(related)) {
       document.querySelectorAll('.sub-category-box').forEach(d => {
    d.classList.remove('active');
});
activeCategoryDropdown = null;
    }
});

        categoryBar.addEventListener('scroll', refreshCategoryDropdown, { passive: true });
   
        window.addEventListener('scroll', refreshCategoryDropdown, { passive: true });
        window.addEventListener('resize', () => {
            updateCategoryBarLayout();
            refreshCategoryDropdown();
        });
window.refreshCategoryBarLayout = () => {
    updateCategoryBarLayout();
    refreshCategoryDropdown();
};

updateCategoryBarLayout();

// 🔥 ADD THIS HERE
categoryBar.addEventListener('mouseenter', () => {
    window.refreshCategoryBarLayout?.();
});

}
    
    
    // ==================== CART FUNCTIONALITY ====================
    
    // Show cart toast notification
    window.showCartToast = function(message, type = 'success') {
        const existingToast = document.querySelector('.cart-toast');
        if (existingToast) {
            existingToast.remove();
        }
        
        const toast = document.createElement('div');
        toast.className = 'cart-toast ' + type;
        toast.innerHTML = `
            <div class="cart-toast-content">
                <span>${message}</span>
                <a href="${BASE_CONFIG.url('cart.php')}" class="cart-toast-btn">View Cart</a>
            </div>
        `;
        
        document.body.appendChild(toast);
        setTimeout(() => toast.classList.add('show'), 100);
        setTimeout(() => {
            toast.classList.remove('show');
            setTimeout(() => toast.remove(), 300);
        }, 3500);
    };

    function escapeCartDialogHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function(char) {
            return ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            })[char] || char;
        });
    }

    function ensureCartReplaceDialog() {
        if (!document.getElementById('cart-replace-dialog-styles')) {
            const style = document.createElement('style');
            style.id = 'cart-replace-dialog-styles';
            style.textContent = `
                .cart-replace-overlay {
                    position: fixed;
                    inset: 0;
                    background: rgba(15, 23, 42, 0.68);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 18px;
                    z-index: 100001;
                    opacity: 0;
                    pointer-events: none;
                    transition: opacity 0.22s ease;
                }
                .cart-replace-overlay.is-visible {
                    opacity: 1;
                    pointer-events: auto;
                }
                .cart-replace-dialog {
                    width: min(100%, 420px);
                    background: #ffffff;
                    border-radius: 28px;
                    padding: 28px 24px 24px;
                    box-shadow: 0 28px 70px rgba(15, 23, 42, 0.22);
                    text-align: center;
                    transform: translateY(24px) scale(0.96);
                    transition: transform 0.22s ease;
                }
                .cart-replace-overlay.is-visible .cart-replace-dialog {
                    transform: translateY(0) scale(1);
                }
                .cart-replace-icon {
                    width: 88px;
                    height: 88px;
                    margin: 0 auto 18px;
                    border-radius: 26px;
                    background: linear-gradient(135deg, #fff3d6, #ffe4b8);
                    color: #f97316;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 42px;
                }
                .cart-replace-title {
                    margin: 0;
                    color: #f97316;
                    font-size: 28px;
                    font-weight: 800;
                }
                .cart-replace-copy {
                    margin: 14px 0 0;
                    color: #475569;
                    font-size: 16px;
                    line-height: 1.6;
                }
                .cart-replace-shop-row {
                    margin-top: 18px;
                    display: flex;
                    flex-wrap: wrap;
                    justify-content: center;
                    gap: 8px;
                }
                .cart-replace-shop-pill {
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    min-height: 34px;
                    padding: 7px 14px;
                    border-radius: 999px;
                    background: #fff7ed;
                    color: #c2410c;
                    font-size: 13px;
                    font-weight: 700;
                }
                .cart-replace-actions {
                    display: grid;
                    grid-template-columns: repeat(2, minmax(0, 1fr));
                    gap: 12px;
                    margin-top: 24px;
                }
                .cart-replace-btn {
                    border: none;
                    border-radius: 999px;
                    min-height: 50px;
                    font-size: 16px;
                    font-weight: 700;
                    cursor: pointer;
                    transition: transform 0.16s ease, box-shadow 0.16s ease, background 0.16s ease;
                }
                .cart-replace-btn:hover {
                    transform: translateY(-1px);
                }
                .cart-replace-btn--secondary {
                    background: #f8fafc;
                    color: #f97316;
                    box-shadow: inset 0 0 0 1px rgba(249, 115, 22, 0.14);
                }
                .cart-replace-btn--primary {
                    background: linear-gradient(135deg, #ff7a1a, #ff5c3b);
                    color: #ffffff;
                    box-shadow: 0 14px 30px rgba(249, 115, 22, 0.24);
                }
                @media (max-width: 520px) {
                    .cart-replace-dialog {
                        padding: 24px 18px 20px;
                        border-radius: 24px;
                    }
                    .cart-replace-title {
                        font-size: 24px;
                    }
                    .cart-replace-copy {
                        font-size: 15px;
                    }
                }
            `;
            document.head.appendChild(style);
        }

        let overlay = document.getElementById('cart-replace-overlay');
        if (overlay) {
            return overlay;
        }

        overlay = document.createElement('div');
        overlay.id = 'cart-replace-overlay';
        overlay.className = 'cart-replace-overlay';
        overlay.innerHTML = `
            <div class="cart-replace-dialog" role="dialog" aria-modal="true" aria-labelledby="cart-replace-title">
                <div class="cart-replace-icon">
                    <i class="fa-solid fa-cart-shopping" aria-hidden="true"></i>
                </div>
                <h3 class="cart-replace-title" id="cart-replace-title">Replace Cart Items?</h3>
                <p class="cart-replace-copy" id="cart-replace-copy"></p>
                <div class="cart-replace-shop-row" id="cart-replace-shops"></div>
                <div class="cart-replace-actions">
                    <button type="button" class="cart-replace-btn cart-replace-btn--secondary" id="cart-replace-cancel">Not Now</button>
                    <button type="button" class="cart-replace-btn cart-replace-btn--primary" id="cart-replace-confirm">Replace</button>
                </div>
            </div>
        `;

        overlay.addEventListener('click', function(event) {
            if (event.target === overlay) {
                overlay.classList.remove('is-visible');
                document.body.style.removeProperty('overflow');
            }
        });

        document.body.appendChild(overlay);
        return overlay;
    }

    window.clearCartStateMap = function(cartState) {
        if (!cartState || typeof cartState !== 'object') {
            return;
        }

        Object.keys(cartState).forEach(function(key) {
            delete cartState[key];
        });
    };

    window.handleCartReplaceResponse = function(data, onConfirmReplace) {
        if (!data || !data.requires_replace) {
            return false;
        }

        const overlay = ensureCartReplaceDialog();
        const copy = overlay.querySelector('#cart-replace-copy');
        const shops = overlay.querySelector('#cart-replace-shops');
        const cancelBtn = overlay.querySelector('#cart-replace-cancel');
        const confirmBtn = overlay.querySelector('#cart-replace-confirm');
        const cartShops = Array.isArray(data.cart_shops) ? data.cart_shops.filter(Boolean) : [];
        const incomingShopName = String((data.incoming_shop && data.incoming_shop.name) || '').trim();
        const fallbackMessage = incomingShopName !== ''
            ? `You can order from only ${data.shop_limit || 3} shops at a time. Replace your current cart with items from ${incomingShopName}?`
            : `You can order from only ${data.shop_limit || 3} shops at a time.`;

        if (copy) {
            copy.textContent = data.message || fallbackMessage;
        }

        if (shops) {
            const pills = cartShops.map(function(shopName) {
                return `<span class="cart-replace-shop-pill">${escapeCartDialogHtml(shopName)}</span>`;
            });

            if (incomingShopName !== '') {
                pills.push(`<span class="cart-replace-shop-pill">${escapeCartDialogHtml(incomingShopName)}</span>`);
            }

            shops.innerHTML = pills.join('');
            shops.style.display = pills.length > 0 ? 'flex' : 'none';
        }

        const closeDialog = function() {
            overlay.classList.remove('is-visible');
            document.body.style.removeProperty('overflow');
            confirmBtn.onclick = null;
            cancelBtn.onclick = null;
        };

        cancelBtn.onclick = closeDialog;
        confirmBtn.onclick = function() {
            closeDialog();
            if (typeof onConfirmReplace === 'function') {
                onConfirmReplace();
            }
        };

        document.body.style.overflow = 'hidden';
        overlay.classList.add('is-visible');
        return true;
    };
    
    // Quick add to cart (for product listings)
    window.quickAdd = function(variantId, tableNameOrForceReplace = '', forceReplace = false) {
        if (!variantId || variantId <= 0) {
            showCartToast('Invalid product', 'error');
            return;
        }

        let tableName = '';
        if (typeof tableNameOrForceReplace === 'boolean') {
            forceReplace = tableNameOrForceReplace;
        } else {
            tableName = String(tableNameOrForceReplace || '').trim();
        }
        
        fetch(BASE_CONFIG.ajax('cart_actions.php'), {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: `action=add&variant_id=${variantId}&qty=1${tableName ? `&table_name=${encodeURIComponent(tableName)}` : ''}${forceReplace ? '&force_replace=1' : ''}`
        })
        .then(r => r.json())
        .then(d => {
            if (window.handleCartReplaceResponse && window.handleCartReplaceResponse(d, function() {
                window.quickAdd(variantId, tableName, true);
            })) {
                return;
            }

            if (d.ok) {
                showCartToast('Product added to cart!', 'success');
                updateCartCount(d.count);
            } else {
                showCartToast(d.error || 'Failed to add item', 'error');
            }
        })
        .catch(err => {
            console.error('Cart error:', err);
            showCartToast('Network error. Please try again.', 'error');
        });
    };
    
    // Update cart count in header (GLOBAL FUNCTION)
    window.updateCartCount = function(count) {
        const cartCountEl = document.getElementById('cartCount');
        if (cartCountEl && count !== undefined) {
            cartCountEl.textContent = count;
            
            // Animate cart icon
            const cartLink = document.querySelector('.cart-link');
            if (cartLink) {
                cartLink.style.transform = 'scale(1.2)';
                setTimeout(() => {
                    cartLink.style.transform = 'scale(1)';
                }, 200);
            }
        }
    };
    
    // Legacy add to cart buttons (kept for compatibility)
    const addToCartButtons = document.querySelectorAll('.add-to-cart-btn[data-product-id]');
    
    addToCartButtons.forEach(btn => {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            
            // Redirect to product page for variant selection
            const productId = this.getAttribute('data-product-id');
            if (productId) {
                window.location.href = `product_view.php?pmid=${productId}`;
            }
        });
    });
    
    
    // ==================== CART TOAST STYLES ====================
    
    // Add cart toast styles if not already present
    if (!document.getElementById('cart-toast-styles')) {
        const style = document.createElement('style');
        style.id = 'cart-toast-styles';
        style.textContent = `
            .cart-toast {
                position: fixed;
                bottom: -100px;
                right: 20px;
                background: #16a34a;
                color: white;
                padding: 16px 24px;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                z-index: 10000;
                transition: bottom 0.3s ease;
                max-width: 400px;
            }
            .cart-toast.show {
                bottom: 20px;
            }
            .cart-toast.error {
                background: #dc2626;
            }
            .cart-toast-content {
                display: flex;
                align-items: center;
                gap: 16px;
                justify-content: space-between;
            }
            .cart-toast-btn {
                background: white;
                color: #16a34a;
                padding: 6px 12px;
                border-radius: 4px;
                text-decoration: none;
                font-weight: 600;
                font-size: 14px;
                white-space: nowrap;
            }
            .cart-toast.error .cart-toast-btn {
                color: #dc2626;
            }
        `;
        document.head.appendChild(style);
    }
    
    
    // ==================== TOUCH SWIPE FOR CATEGORIES (MOBILE) ====================
    
    if (categoryBar && 'ontouchstart' in window) {
        let startX = 0;
        let scrollLeft = 0;
        let isDown = false;
        
        categoryBar.addEventListener('touchstart', (e) => {
            isDown = true;
            startX = e.touches[0].pageX - categoryBar.offsetLeft;
            scrollLeft = categoryBar.scrollLeft;
        });
        
        categoryBar.addEventListener('touchend', () => {
            isDown = false;
        });
        
        categoryBar.addEventListener('touchmove', (e) => {
            if (!isDown) return;
            e.preventDefault();
            const x = e.touches[0].pageX - categoryBar.offsetLeft;
            const walk = (x - startX) * 2;
            categoryBar.scrollLeft = scrollLeft - walk;
        });
    }
    
    
    // ==================== PREVENT ZOOM ON DOUBLE TAP (iOS) ====================
    
    let lastTouchEnd = 0;
    document.addEventListener('touchend', function(e) {
        const now = Date.now();
        if (now - lastTouchEnd <= 300) {
            e.preventDefault();
        }
        lastTouchEnd = now;
    }, false);
    
    
    // ==================== LOG DEVICE INFO ====================
    
    console.log('📱 Mahinzo Frontend Loaded');
    console.log('Device:', getDeviceType());
    console.log('Screen:', window.innerWidth + 'x' + window.innerHeight);
    console.log('Orientation:', window.innerHeight > window.innerWidth ? 'Portrait' : 'Landscape');
    
    // Load wishlist states for logged in users
    if (document.body.dataset.userLoggedIn === 'true') {
        loadWishlistStates();
    }
    
});
// Header shadow only after scroll
document.addEventListener("scroll", () => {
    const header = document.querySelector(".site-header");
    if (!header) return;

    if (window.scrollY > 10) {
        header.classList.add("scrolled");
    } else {
        header.classList.remove("scrolled");
    }
});
// ==================== CATEGORY BAR – GLOBAL BEHAVIOUR ====================

document.addEventListener("DOMContentLoaded", () => {

    const categoryBar = document.querySelector(".category-bar-shell");
    const toggleBtn  = document.querySelector(".category-toggle");
    const toggleIcon = document.querySelector(".category-toggle-icon");

    if (!categoryBar || !toggleBtn) return;

    let openedByClick = false;
    let hovering = false;

    function showBar() {
        categoryBar.style.display = "block";
        window.requestAnimationFrame(() => {
            window.refreshCategoryBarLayout?.();
        });
        toggleIcon?.classList.remove("fa-caret-down");
        toggleIcon?.classList.add("fa-caret-up");
    }

    function hideBar() {
        categoryBar.style.display = "none";
        toggleIcon?.classList.remove("fa-caret-up");
        toggleIcon?.classList.add("fa-caret-down");
    }

    // CLICK toggle
    toggleBtn.addEventListener("click", (e) => {
        e.preventDefault();
        e.stopPropagation();

        openedByClick = !openedByClick;
        openedByClick ? showBar() : hideBar();
    });

    // HOVER show
    toggleBtn.addEventListener("mouseenter", () => {
        hovering = true;
        showBar();
    });

    categoryBar.addEventListener("mouseenter", () => {
        hovering = true;
        showBar();
    });

    // HOVER leave hide
    toggleBtn.addEventListener("mouseleave", () => {
        hovering = false;
        setTimeout(() => {
            if (!openedByClick && !hovering) hideBar();
        }, 150);
    });

    categoryBar.addEventListener("mouseleave", () => {
        hovering = false;
        setTimeout(() => {
            if (!openedByClick && !hovering) hideBar();
        }, 150);
    });

    // OUTSIDE click close
    document.addEventListener("click", (e) => {
        if (!toggleBtn.contains(e.target) && !categoryBar.contains(e.target)) {
            openedByClick = false;
            hideBar();
        }
    });

    // DEFAULT STATE
    hideBar();
});
document.addEventListener("DOMContentLoaded", function () {
document.querySelectorAll('.subcategory-scroll-wrap').forEach(wrap => {
    const row = wrap.querySelector('.subcategory-row');
    const leftBtn = wrap.querySelector('.sub-scroll-btn.left');
        const rightBtn = wrap.querySelector('.sub-scroll-btn.right');

        if (!row || !leftBtn || !rightBtn) return;

        const sourceCards = Array.from(row.children).map(card => card.cloneNode(true));
        if (!sourceCards.length) return;

        let cloneIndex = 0;
        let isAnimating = false;

        const getGap = () => {
            const styles = getComputedStyle(row);
            return parseInt(styles.columnGap || styles.gap || 0, 10) || 0;
        };

        const getMove = () => {
            const firstCard = row.children[0];
            if (!firstCard) return 0;
            return firstCard.getBoundingClientRect().width + getGap();
        };

        const ensureRepeatedCards = () => {
            const move = getMove();
            if (!move) return;

            const visibleSlots = Math.max(1, Math.ceil((row.clientWidth + getGap()) / move));
            const minimumCards = Math.max(visibleSlots * 2, sourceCards.length + visibleSlots);

            while (row.children.length < minimumCards) {
                const clone = sourceCards[cloneIndex % sourceCards.length].cloneNode(true);
                clone.dataset.loopClone = 'true';
                row.appendChild(clone);
                cloneIndex += 1;
            }
        };

        ensureRepeatedCards();
        window.addEventListener('resize', ensureRepeatedCards);

        leftBtn.addEventListener('click', () => {
            if (isAnimating || row.children.length < 2) return;

            ensureRepeatedCards();

            const move = getMove();
            if (!move) return;

            isAnimating = true;
            row.style.transition = 'none';
            row.insertBefore(row.lastElementChild, row.firstElementChild);
            row.style.transform = `translateX(-${move}px)`;

            requestAnimationFrame(() => {
                row.style.transition = 'transform 0.35s ease';
                row.style.transform = 'translateX(0)';
            });

            window.setTimeout(() => {
                row.style.transition = 'none';
                row.style.transform = 'translateX(0)';
                isAnimating = false;
            }, 350);
        });

        rightBtn.addEventListener('click', () => {
            if (isAnimating || row.children.length < 2) return;

            ensureRepeatedCards();

            const move = getMove();
            if (!move) return;

            isAnimating = true;
            row.style.transition = 'transform 0.35s ease';
            row.style.transform = `translateX(-${move}px)`;

            window.setTimeout(() => {
                row.style.transition = 'none';
                row.appendChild(row.firstElementChild);
                row.style.transform = 'translateX(0)';
                isAnimating = false;
            }, 350);
        });
    });
   
});

document.addEventListener("DOMContentLoaded", function () {

    document.querySelectorAll('.infinite-carousel').forEach(wrapper => {

        const row = wrapper.querySelector('.product-row');
        const leftBtn =
            wrapper.querySelector('.product-scroll-btn.left') ||
            wrapper.querySelector('.sub-scroll-btn.left');

        const rightBtn =
            wrapper.querySelector('.product-scroll-btn.right') ||
            wrapper.querySelector('.sub-scroll-btn.right');

        if (!row || !leftBtn || !rightBtn) return;

        const getMove = () =>
            row.children[0]?.offsetWidth +
            parseInt(getComputedStyle(row).gap || 20);

        // 👉 RIGHT CLICK
        rightBtn.addEventListener('click', () => {

            const move = getMove();

            row.style.transition = 'transform 0.35s ease';
            row.style.transform = `translateX(-${move}px)`;

            setTimeout(() => {

                row.style.transition = 'none';
                row.appendChild(row.firstElementChild);
                row.style.transform = 'translateX(0)';

            }, 350);

        });

        // 👉 LEFT CLICK
        leftBtn.addEventListener('click', () => {

            const move = getMove();

            row.style.transition = 'none';
            row.insertBefore(row.lastElementChild, row.firstElementChild);
            row.style.transform = `translateX(-${move}px)`;

            requestAnimationFrame(() => {
                row.style.transition = 'transform 0.35s ease';
                row.style.transform = 'translateX(0)';
            });

        });

    });

});

// ==================== GLOBAL AJAX LOADER ====================
// Inject loader overlay if not present
if (!document.getElementById('global-loader')) {
    const loader = document.createElement('div');
    loader.id = 'global-loader';
    loader.className = 'loader-overlay';
    loader.innerHTML = '<div class="loader-spinner"></div>';
    document.body.appendChild(loader);
}
// Add loader CSS if not present
if (!document.getElementById('loader-css')) {
    const link = document.createElement('link');
    link.id = 'loader-css';
    link.rel = 'stylesheet';
    link.href = BASE_CONFIG.asset('css/loader.css');
    document.head.appendChild(link);
}
// Show/hide loader on AJAX events
(function() {
    const enableGlobalAjaxLoader = document.body?.dataset.ajaxLoader === 'true';
    if (!enableGlobalAjaxLoader) {
        document.getElementById('global-loader')?.classList.remove('active');
        return;
    }

    let ajaxCount = 0;
    let pendingLoaderWhilePageLoading = false;

    function getGlobalLoader() {
        return document.getElementById('global-loader');
    }

    function isPageLoaderVisible() {
        const pageLoader = document.getElementById('page-loader');
        return !!(
            document.body?.classList.contains('page-loading') &&
            pageLoader &&
            !pageLoader.classList.contains('is-hidden')
        );
    }

    function showLoader() {
        const globalLoader = getGlobalLoader();
        if (!globalLoader) return;

        if (isPageLoaderVisible()) {
            pendingLoaderWhilePageLoading = ajaxCount > 0;
            globalLoader.classList.remove('active');
            return;
        }

        pendingLoaderWhilePageLoading = false;
        globalLoader.classList.add('active');
    }

    function hideLoader() {
        pendingLoaderWhilePageLoading = false;
        getGlobalLoader()?.classList.remove('active');
    }

    window.addEventListener('page-loader-shown', function() {
        pendingLoaderWhilePageLoading = ajaxCount > 0;
        getGlobalLoader()?.classList.remove('active');
    });

    window.addEventListener('page-loader-hidden', function() {
        if (ajaxCount > 0 || pendingLoaderWhilePageLoading) {
            showLoader();
        }
    });

    // Patch XMLHttpRequest
    const origOpen = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function() {
        this.addEventListener('loadstart', function() {
            ajaxCount++;
            showLoader();
        });
        this.addEventListener('loadend', function() {
            ajaxCount--;
            if (ajaxCount <= 0) {
                ajaxCount = 0;
                hideLoader();
            }
        });
        origOpen.apply(this, arguments);
    };
    // Patch fetch
    const origFetch = window.fetch;
    window.fetch = function() {
        ajaxCount++;
        showLoader();
        return origFetch.apply(this, arguments)
            .finally(() => {
                ajaxCount--;
                if (ajaxCount <= 0) {
                    ajaxCount = 0;
                    hideLoader();
                }
            });
    };
})();