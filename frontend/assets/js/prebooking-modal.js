/**
 * Prebooking Modal System
 * Handles prebooking popup, date selection, quantity, and submission
 */

const PrebookingModal = {
    modal: null,
    overlay: null,
    currentProduct: null,
    selectedVariantWeight: 0.5,
    
    init() {
        this.createModal();
        this.attachEventListeners();
        this.setMinDate();
    },
    
    createModal() {
        // Create modal HTML
        const modalHTML = `
            <div id="prebookingModalOverlay" class="prebooking-modal-overlay">
                <div class="prebooking-modal">
                    <div class="prebooking-modal-header">
                        <h2>
                            <i class="fa fa-calendar-check"></i>
                            Pre-Book Product
                        </h2>
                        <button class="prebooking-close-btn" onclick="PrebookingModal.close()">
                            <i class="fa fa-times"></i>
                        </button>
                    </div>
                    
                    <div class="prebooking-modal-body">
                        <div class="prebooking-alert prebooking-alert-info">
                            <i class="fa fa-info-circle"></i>
                            <span>This is a pre-booking product. Select your preferred delivery date and quantity.</span>
                        </div>
                        
                        <div class="prebooking-product-info">
                            <img id="prebookingProductImage" src="" alt="" class="prebooking-product-image">
                            <div class="prebooking-product-details">
                                <h3 id="prebookingProductName"></h3>
                                <div id="prebookingProductTamil" class="tamil-name"></div>
                                <div class="price">₹<span id="prebookingProductPrice"></span></div>
                            </div>
                        </div>
                        
                        <form id="prebookingForm">
                            <div class="prebooking-form-group">
                                <label for="prebookingDeliveryDate">
                                    Delivery Date <span class="required">*</span>
                                </label>
                                <input 
                                    type="date" 
                                    id="prebookingDeliveryDate" 
                                    name="delivery_date"
                                    required
                                >
                                <div class="helper-text">
                                    <i class="fa fa-calendar"></i>
                                    Select when you want this product delivered
                                </div>
                            </div>
                            
                            <div class="prebooking-form-group">
                                <label for="prebookingQuantity">
                                    Quantity (kg) <span class="required">*</span>
                                </label>
                                
                                <!-- Variant Buttons -->
                                <div id="prebookingVariants" class="prebooking-variants" style="display: none; margin-bottom: 12px;">
                                    <!-- Variants will be populated dynamically -->
                                </div>
                                
                                <div class="prebooking-quantity-controls">
                                    <button type="button" class="prebooking-quantity-btn" onclick="PrebookingModal.decreaseQuantity()">
                                        <i class="fa fa-minus"></i>
                                    </button>
                                    <input 
                                        type="number" 
                                        id="prebookingQuantity" 
                                        name="quantity"
                                        class="prebooking-quantity-input"
                                        min="1"
                                        max="8"
                                        step="1"
                                        value="1"
                                        required
                                        oninput="PrebookingModal.updateAmount()"
                                    >
                                    <button type="button" class="prebooking-quantity-btn" onclick="PrebookingModal.increaseQuantity()">
                                        <i class="fa fa-plus"></i>
                                    </button>
                                </div>
                                <div class="helper-text">
                                    <i class="fa fa-weight"></i>
                                    Total Weight: <span id="totalWeightDisplay">0.5 kg</span>
                                </div>
                            </div>
                            
                            <div class="prebooking-form-group">
                                <label for="prebookingInstructions">
                                    Special Instructions (Optional)
                                </label>
                                <textarea 
                                    id="prebookingInstructions" 
                                    name="special_instructions"
                                    placeholder="E.g., Cut into small pieces, Extra cleaning required, etc."
                                ></textarea>
                            </div>
                            
                            <div class="prebooking-amount-summary">
                                <div class="prebooking-amount-row">
                                    <span>Variant Price:</span>
                                    <span>₹<span id="summaryUnitPrice">0</span></span>
                                </div>
                                <div class="prebooking-amount-row">
                                    <span>Quantity:</span>
                                    <span><span id="summaryQuantity">0</span> units (<span id="summaryTotalWeight">0</span> kg)</span>
                                </div>
                                <div class="prebooking-amount-row">
                                    <span>Total Amount:</span>
                                    <span>₹<span id="summaryTotalAmount">0</span></span>
                                </div>
                            </div>
                            
                            <div class="prebooking-alert prebooking-alert-warning">
                                <i class="fa fa-clock"></i>
                                <span>Your pre-booking will be confirmed by the shop within 24 hours.</span>
                            </div>
                        </form>
                    </div>
                    
                    <div class="prebooking-modal-footer">
                        <button type="button" class="prebooking-btn prebooking-btn-cancel" onclick="PrebookingModal.close()">
                            <i class="fa fa-times"></i>
                            Cancel
                        </button>
                        <button type="button" class="prebooking-btn prebooking-btn-submit" onclick="PrebookingModal.submit()">
                            <i class="fa fa-check"></i>
                            Confirm Pre-Booking
                        </button>
                    </div>
                </div>
            </div>
        `;
        
        // Append to body
        document.body.insertAdjacentHTML('beforeend', modalHTML);
        
        this.modal = document.getElementById('prebookingModalOverlay');
        this.overlay = this.modal;
        
        console.log('Modal created:', this.modal ? 'Success' : 'Failed');
        if (this.modal) {
            console.log('Modal element:', this.modal);
        } else {
            console.error('Failed to create modal element!');
        }
    },
    
    attachEventListeners() {
        // Close on overlay click
        this.overlay.addEventListener('click', (e) => {
            if (e.target === this.overlay) {
                this.close();
            }
        });
        
        // Close on ESC key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && this.overlay.classList.contains('active')) {
                this.close();
            }
        });
    },
    
    setMinDate() {
        const today = new Date();
        const tomorrow = new Date(today);
        tomorrow.setDate(tomorrow.getDate() + 1);
        
        const minDate = tomorrow.toISOString().split('T')[0];
        const dateInput = document.getElementById('prebookingDeliveryDate');
        if (dateInput) {
            dateInput.min = minDate;
            dateInput.value = minDate;
        }
    },
    
    open(product) {
        console.log('PrebookingModal.open called with:', product);
        
        if (!this.overlay) {
            console.error('Modal overlay not initialized!');
            alert('Error: Modal not initialized. Please refresh the page.');
            return;
        }
        
        // Check if user is logged in before opening modal
        fetch('ajax/check_login.php')
            .then(res => {
                console.log('Login check response:', res);
                return res.json();
            })
            .then(data => {
                console.log('Login check data:', data);
                
                if (!data.logged_in) {
                    console.log('User not logged in, redirecting...');
                    // User not logged in - redirect to login
                    const message = 'Please login to place a pre-booking order';
                    const currentPage = window.location.pathname.split('/').pop() + window.location.search;
                    const loginUrl = 'login.php?redirect=' + encodeURIComponent(currentPage) + '&message=' + encodeURIComponent(message);
                    window.location.href = loginUrl;
                    return;
                }
                
                console.log('User is logged in, opening modal...');
                
                // User is logged in - proceed to open modal
                this.currentProduct = product;
                
                // Populate product details
                document.getElementById('prebookingProductImage').src = product.image || '/assets/images/no-image.png';
                document.getElementById('prebookingProductName').textContent = product.name || '';
                document.getElementById('prebookingProductTamil').textContent = product.tamil_name || '';
                document.getElementById('prebookingProductPrice').textContent = parseFloat(product.price || 0).toFixed(2);
                
                // Populate variants if available
                this.populateVariants(product);
                
                // Reset form
                document.getElementById('prebookingForm').reset();
                document.getElementById('prebookingQuantity').value = '1';
                this.setMinDate();
                this.updateAmount();
                
                // Show modal
                this.overlay.classList.add('active');
                document.body.style.overflow = 'hidden';
            })
            .catch(err => {
                console.error('Login check error:', err);
                alert('Unable to verify login status. Please try again.');
            });
    },
    
    close() {
        this.overlay.classList.remove('active');
        document.body.style.overflow = '';
        this.currentProduct = null;
    },
    
    populateVariants(product) {
        const variantsContainer = document.getElementById('prebookingVariants');
        
        console.log('populateVariants called:', product.variants);
        
        // Check if product has variants
        if (!product.variants || product.variants.length === 0) {
            variantsContainer.style.display = 'none';
            console.log('No variants available');
            return;
        }
        
        // Clear existing variants
        variantsContainer.innerHTML = '';
        variantsContainer.style.display = 'flex';
        
        // Create variant buttons
        product.variants.forEach((variant, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'prebooking-variant-btn' + (index === 0 ? ' active' : '');
            button.textContent = variant.name;
            button.dataset.price = variant.price;
            button.dataset.weight = this.extractWeight(variant.name);
            button.onclick = () => this.selectVariant(button, variant);
            variantsContainer.appendChild(button);
        });
        
        // Select first variant by default
        if (product.variants[0]) {
            const firstVariant = product.variants[0];
            this.currentProduct.price = parseFloat(firstVariant.price);
            this.selectedVariantWeight = this.extractWeight(firstVariant.name);
            
            console.log('First variant selected by default:');
            console.log('- Price:', this.currentProduct.price);
            console.log('- Weight:', this.selectedVariantWeight);
        }
    },
    
    extractWeight(variantName) {
        // Extract weight from variant name (e.g., "250g" -> 0.25, "500g" -> 0.5, "1kg" -> 1)
        const match = variantName.match(/(\d+(?:\.\d+)?)\s*(kg|g)/i);
        if (!match) return 0.5; // default
        
        const value = parseFloat(match[1]);
        const unit = match[2].toLowerCase();
        
        return unit === 'kg' ? value : value / 1000;
    },
    
    selectVariant(button, variant) {
        console.log('selectVariant called:', variant);
        
        // Remove active class from all variant buttons
        document.querySelectorAll('.prebooking-variant-btn').forEach(btn => {
            btn.classList.remove('active');
        });
        
        // Add active class to selected button
        button.classList.add('active');
        
        // Update current product price and weight
        const newPrice = parseFloat(variant.price);
        this.currentProduct.price = newPrice;
        this.selectedVariantWeight = parseFloat(button.dataset.weight) || 0.5;
        
        console.log('Updated price:', newPrice);
        console.log('Updated weight:', this.selectedVariantWeight);
        
        // Update displayed price in product info
        document.getElementById('prebookingProductPrice').textContent = newPrice.toFixed(2);
        
        // Reset quantity to 1 when variant changes
        document.getElementById('prebookingQuantity').value = 1;
        
        // Recalculate amount with new price
        this.updateAmount();
        
        console.log('Amount updated after variant change');
    },
    
    increaseQuantity() {
        const input = document.getElementById('prebookingQuantity');
        let count = parseInt(input.value) || 1;
        const newCount = count + 1;
        
        // Simple increment like normal cart
        input.value = newCount;
        this.updateAmount();
    },
    
    decreaseQuantity() {
        const input = document.getElementById('prebookingQuantity');
        let count = parseInt(input.value) || 1;
        const newCount = Math.max(1, count - 1); // Minimum 1
        
        input.value = newCount;
        this.updateAmount();
    },
    
    updateAmount() {
        const input = document.getElementById('prebookingQuantity');
        let count = parseInt(input.value) || 1;
        
        console.log('=== updateAmount (SIMPLE CART LOGIC) ===');
        console.log('Count:', count);
        console.log('Variant Price:', this.currentProduct?.price);
        
        // Enforce minimum count
        if (count < 1) {
            count = 1;
            input.value = count;
        }
        
        // SIMPLE CALCULATION like normal cart: price × count
        const variantPrice = parseFloat(this.currentProduct?.price || 0);
        const totalAmount = variantPrice * count;
        
        // For display: calculate actual weight
        const totalWeight = count * this.selectedVariantWeight;
        
        console.log('Calculation:');
        console.log('- Quantity (count):', count);
        console.log('- Variant Price:', variantPrice);
        console.log('- Total Amount:', totalAmount, '(price × count)');
        console.log('- Total Weight:', totalWeight, 'kg (for display only)');
        
        // Update displays
        document.getElementById('summaryUnitPrice').textContent = variantPrice.toFixed(2);
        document.getElementById('summaryQuantity').textContent = count;
        document.getElementById('summaryTotalWeight').textContent = totalWeight.toFixed(2);
        document.getElementById('summaryTotalAmount').textContent = totalAmount.toFixed(2);
        document.getElementById('totalWeightDisplay').textContent = totalWeight.toFixed(2) + ' kg';
        
        console.log('=== updateAmount completed ===');
    },
    
    async submit() {
        const form = document.getElementById('prebookingForm');
        
        console.log('=== SUBMIT STARTED ===');
        
        // Validate form
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }
        
        const deliveryDate = document.getElementById('prebookingDeliveryDate').value;
        const count = parseInt(document.getElementById('prebookingQuantity').value) || 1;
        const instructions = document.getElementById('prebookingInstructions').value;
        
        // SIMPLE CALCULATION like normal cart
        const variantPrice = parseFloat(this.currentProduct?.price || 0);
        const totalAmount = variantPrice * count;
        
        // Calculate weight for display/storage
        const totalWeightKg = count * this.selectedVariantWeight;
        
        console.log('Form values:', {
            deliveryDate,
            count,
            variantPrice,
            totalAmount: totalAmount + ' (price × count)',
            selectedVariantWeight: this.selectedVariantWeight,
            totalWeightKg: totalWeightKg + ' kg (for display)',
            product: this.currentProduct
        });
        
        // Remove weight validation - allow any count
        // User can order as many units as they want
        
        // Disable submit button
        const submitBtn = document.querySelector('.prebooking-btn-submit');
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fa fa-spinner fa-spin"></i> Processing...';
        
        const requestData = {
            product_master_id: this.currentProduct.id,
            product_name: this.currentProduct.name,
            product_image: this.currentProduct.image,
            shop_id: this.currentProduct.shop_id || null,
            shop_name: this.currentProduct.shop_name || null,
            quantity: totalWeightKg, // Store weight in DB for consistency
            unit_price: variantPrice, // Variant price (not per-kg)
            total_amount: totalAmount, // price × count
            delivery_date: deliveryDate,
            special_instructions: instructions
        };
        
        console.log('Sending request data:', requestData);
        
        try {
            const response = await fetch('ajax/submit_prebooking.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(requestData)
            });
            
            console.log('Response status:', response.status, response.statusText);
            
            const data = await response.json();
            
            console.log('Submission response:', data);
            
            if (data.success) {
                // Show cart-style toast notification
                if (typeof window.showCartToast === 'function') {
                    window.showCartToast('✅ Pre-booked successfully!', 'success');
                }
                
                // Close modal immediately
                this.close();
                
                // Redirect to prebooking page after 1 second
                setTimeout(() => {
                    window.location.href = 'prebooking.php';
                }, 1000);
            } else {
                const errorMsg = data.message || 'Failed to submit pre-booking';
                
                // Show error toast
                if (typeof window.showCartToast === 'function') {
                    window.showCartToast(errorMsg, 'error');
                }
                
                console.error('Submission error:', data);
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fa fa-check"></i> Confirm Pre-Booking';
            }
        } catch (error) {
            console.error('Error:', error);
            
            // Show error toast
            if (typeof window.showCartToast === 'function') {
                window.showCartToast('Network error. Please try again.', 'error');
            }
            
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fa fa-check"></i> Confirm Pre-Booking';
        }
    }
};

// Initialize on page load
document.addEventListener('DOMContentLoaded', () => {
    console.log('Prebooking modal script loaded');
    PrebookingModal.init();
    
    // Add click listeners to all prebooking buttons
    const prebookButtons = document.querySelectorAll('.prebooking-action-btn, .pv-prebook-btn, .prebook-action-btn');
    console.log('Found prebooking buttons:', prebookButtons.length);
    
    prebookButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            console.log('Prebooking button clicked!', this);
            
            // Try to get data from onclick or data attributes
            const onclickAttr = this.getAttribute('onclick');
            if (onclickAttr && onclickAttr.includes('openPrebookingModal')) {
                console.log('Executing onclick handler');
                // Let the onclick handler execute
                return;
            }
        });
    });
});

// Global function to open prebooking modal (can be called from anywhere)
function openPrebookingModal(product) {
    console.log('openPrebookingModal called with:', product);
    if (!product) {
        console.error('No product data provided!');
        alert('Error: Product data missing');
        return;
    }
    PrebookingModal.open(product);
}

// Also make it available on window
window.openPrebookingModal = openPrebookingModal;
