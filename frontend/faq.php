<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/header.php';
?>

<div style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">
    <h1 style="font-size: 32px; margin-bottom: 20px; color: #333;">Frequently Asked Questions</h1>
    <p style="color: #666; margin-bottom: 30px; font-size: 18px;"><em>Find quick answers to common questions</em></p>

    <div style="background: #f9f9f9; padding: 30px; border-radius: 8px; line-height: 1.8;">
        
        <div style="background: linear-gradient(135deg, #4CAF50 0%, #45a049 100%); padding: 40px; border-radius: 12px; color: white; margin-bottom: 40px; text-align: center;">
            <h2 style="font-size: 28px; margin-top: 0; color: white; margin-bottom: 15px;">How Can We Help You?</h2>
            <p style="font-size: 16px; margin-bottom: 20px;">Browse through our most frequently asked questions</p>
            <div style="max-width: 600px; margin: 0 auto;">
                <input type="text" placeholder="🔍 Search for answers..." style="width: 100%; padding: 15px 20px; border: none; border-radius: 25px; font-size: 16px; box-sizing: border-box;">
            </div>
        </div>

        <!-- Category Navigation -->
        <div style="display: flex; flex-wrap: wrap; gap: 12px; margin-bottom: 40px; justify-content: center;">
            <a href="#orders" style="padding: 10px 20px; background: #4CAF50; color: white; border-radius: 25px; text-decoration: none; font-weight: bold;">📦 Orders</a>
            <a href="#payment" style="padding: 10px 20px; background: #2196F3; color: white; border-radius: 25px; text-decoration: none; font-weight: bold;">💳 Payment</a>
            <a href="#delivery" style="padding: 10px 20px; background: #FF9800; color: white; border-radius: 25px; text-decoration: none; font-weight: bold;">🚚 Delivery</a>
            <a href="#returns" style="padding: 10px 20px; background: #9C27B0; color: white; border-radius: 25px; text-decoration: none; font-weight: bold;">🔄 Returns</a>
            <a href="#account" style="padding: 10px 20px; background: #f44336; color: white; border-radius: 25px; text-decoration: none; font-weight: bold;">👤 Account</a>
        </div>

        <!-- Orders Section -->
        <div id="orders" style="margin-bottom: 40px;">
            <h2 style="font-size: 24px; margin-bottom: 20px; color: #4CAF50;">📦 Orders & Shopping</h2>
            
            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How do I place an order on Mahinzo?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p>Placing an order is simple:</p>
                        <ol style="margin-left: 20px;">
                            <li>Browse products and add items to your cart</li>
                            <li>Click on the cart icon and review your items</li>
                            <li>Click "Proceed to Checkout"</li>
                            <li>Enter or select your delivery address</li>
                            <li>Choose delivery time slot</li>
                            <li>Select payment method and complete payment</li>
                            <li>You'll receive an order confirmation via SMS and email</li>
                        </ol>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">What is the minimum order value?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>The minimum order value varies by location:</p>
                        <ul style="margin-left: 20px;">
                            <li>Standard delivery: ₹100 minimum</li>
                            <li>Express delivery: ₹200 minimum</li>
                            <li>Free delivery on orders above ₹500</li>
                        </ul>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How can I modify or cancel my order?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p><strong>Cancellation:</strong></p>
                        <ul style="margin-left: 20px; margin-bottom: 15px;">
                            <li>Free cancellation within 5 minutes of placing order</li>
                            <li>After 5 minutes, contact customer support at 9962 820 101</li>
                            <li>Cancellation possible before order is dispatched</li>
                        </ul>
                        <p><strong>Modification:</strong> Once placed, orders cannot be modified. Please cancel and place a new order.</p>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">Can I order from multiple shops at once?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>Yes! You can add products from different shops to your cart. Each shop's items will be fulfilled separately, but delivered together in a single order to your address.</p>
                    </div>
                </details>
            </div>
        </div>

        <!-- Payment Section -->
        <div id="payment" style="margin-bottom: 40px;">
            <h2 style="font-size: 24px; margin-bottom: 20px; color: #2196F3;">💳 Payment & Pricing</h2>
            
            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">What payment methods do you accept?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>We accept multiple payment options:</p>
                        <ul style="margin-left: 20px;">
                            <li>Credit/Debit Cards (Visa, Mastercard, RuPay)</li>
                            <li>UPI (Google Pay, PhonePe, Paytm, etc.)</li>
                            <li>Net Banking (all major banks)</li>
                            <li>Digital Wallets (Paytm, PhonePe, Amazon Pay)</li>
                            <li>Cash on Delivery (COD)</li>
                        </ul>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">Is it safe to use my card on Mahinzo?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p>Absolutely! Your payment security is our top priority:</p>
                        <ul style="margin-left: 20px;">
                            <li>256-bit SSL encryption for all transactions</li>
                            <li>PCI DSS compliant payment processing</li>
                            <li>We never store your card CVV/CVC</li>
                            <li>Secure payment gateways (Razorpay, PayU)</li>
                            <li>Two-factor authentication for added security</li>
                        </ul>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How do I apply a coupon or discount code?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>At checkout, you'll see a "Apply Coupon" field. Enter your coupon code and click "Apply". The discount will be reflected in your final order amount.</p>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">What are the delivery charges?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>Delivery charges based on order value:</p>
                        <ul style="margin-left: 20px;">
                            <li>Below ₹200: ₹40</li>
                            <li>₹200 - ₹499: ₹30</li>
                            <li>₹500 and above: <strong style="color: #4CAF50;">FREE</strong></li>
                            <li>Express delivery (1-2 hours): ₹50-₹100 extra</li>
                        </ul>
                    </div>
                </details>
            </div>
        </div>

        <!-- Delivery Section -->
        <div id="delivery" style="margin-bottom: 40px;">
            <h2 style="font-size: 24px; margin-bottom: 20px; color: #FF9800;">🚚 Delivery & Shipping</h2>
            
            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How long does delivery take?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>Delivery times:</p>
                        <ul style="margin-left: 20px;">
                            <li><strong>Standard Delivery:</strong> Same day or next day</li>
                            <li><strong>Express Delivery:</strong> 1-2 hours</li>
                            <li><strong>Scheduled Delivery:</strong> Choose your preferred date and time (up to 3 days in advance)</li>
                        </ul>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">Can I track my order?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p>Yes! Track your order in real-time:</p>
                        <ul style="margin-left: 20px;">
                            <li>Login to your account and visit "My Orders"</li>
                            <li>Click on the order to see live tracking</li>
                            <li>Receive SMS updates at each stage</li>
                            <li>GPS tracking when out for delivery</li>
                        </ul>
                        <p style="margin-top: 15px;"><a href="/mahinzo/frontend/track-order.php" style="color: #FF9800; font-weight: bold;">Track Your Order →</a></p>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">Do you deliver to my area?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>We currently deliver in Aruppukottai and surrounding areas in Virudhunagar district. Enter your pincode at checkout to check if delivery is available in your area. We're constantly expanding to new locations!</p>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">What if I'm not home during delivery?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p>Our delivery partner will call you before arrival. If you're unavailable:</p>
                        <ul style="margin-left: 20px;">
                            <li>We'll attempt a second delivery</li>
                            <li>You can reschedule through customer support</li>
                            <li>Orders can be delivered to a trusted neighbor (with your permission)</li>
                            <li>After 2 failed attempts, order may be cancelled</li>
                        </ul>
                    </div>
                </details>
            </div>
        </div>

        <!-- Returns Section -->
        <div id="returns" style="margin-bottom: 40px;">
            <h2 style="font-size: 24px; margin-bottom: 20px; color: #9C27B0;">🔄 Returns & Refunds</h2>
            
            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">What is your return policy?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p>Returns accepted within <strong>24 hours of delivery</strong> for:</p>
                        <ul style="margin-left: 20px;">
                            <li>Damaged or defective products</li>
                            <li>Incorrect items delivered</li>
                            <li>Missing items from order</li>
                            <li>Expired or near-expiry products</li>
                            <li>Poor quality or substandard products</li>
                        </ul>
                        <p style="margin-top: 15px;"><a href="/mahinzo/frontend/refund.php" style="color: #9C27B0; font-weight: bold;">View Full Return Policy →</a></p>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How do I return a product?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p><strong>Return Process:</strong></p>
                        <ol style="margin-left: 20px;">
                            <li>Contact support within 24 hours: Call 9962 820 101</li>
                            <li>Provide order number and reason for return</li>
                            <li>Share photos if applicable</li>
                            <li>Our team will approve eligible returns</li>
                            <li>We'll arrange free pickup</li>
                            <li>Refund/replacement processed after inspection</li>
                        </ol>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How long does it take to get a refund?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>Refund timelines:</p>
                        <ul style="margin-left: 20px;">
                            <li>UPI/Wallet: 2-4 business days</li>
                            <li>Credit/Debit Card: 5-7 business days</li>
                            <li>Net Banking: 5-7 business days</li>
                            <li>COD orders: Bank transfer within 7-10 days</li>
                        </ul>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">What items cannot be returned?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>Non-returnable items:</p>
                        <ul style="margin-left: 20px;">
                            <li>Fresh fruits and vegetables (unless damaged)</li>
                            <li>Perishable items that are consumed/opened</li>
                            <li>Personal care items with broken seals</li>
                            <li>Cut fruits, salads, prepared foods</li>
                            <li>Products without original packaging</li>
                        </ul>
                    </div>
                </details>
            </div>
        </div>

        <!-- Account Section -->
        <div id="account" style="margin-bottom: 40px;">
            <h2 style="font-size: 24px; margin-bottom: 20px; color: #f44336;">👤 Account & Security</h2>
            
            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How do I create an account?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p>Creating an account is easy:</p>
                        <ol style="margin-left: 20px;">
                            <li>Click "Sign Up" or "Register"</li>
                            <li>Enter your name, phone number, and email</li>
                            <li>Create a strong password</li>
                            <li>Verify your phone number with OTP</li>
                            <li>Start shopping!</li>
                        </ol>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">I forgot my password. What should I do?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>Click "Forgot Password" on the login page. Enter your registered email or phone number. You'll receive a password reset link/OTP to create a new password.</p>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">How do I change my delivery address?</summary>
                    <div style="padding: 20px; color: #666;">
                        <p>Login to your account → Go to "My Addresses" → Add a new address or edit existing ones. During checkout, you can select which address to use for delivery.</p>
                    </div>
                </details>
            </div>

            <div style="background: white; border-radius: 8px; overflow: hidden; margin-bottom: 15px;">
                <details style="cursor: pointer;">
                    <summary style="padding: 20px; font-weight: bold; color: #333; background: #f5f5f5; font-size: 16px;">Is my personal information safe?</summary>
                    <div style="padding: 20px; color: #666; line-height: 1.8;">
                        <p>Yes, absolutely! We take data security seriously:</p>
                        <ul style="margin-left: 20px;">
                            <li>SSL encryption for all data transmission</li>
                            <li>Secure servers with regular backups</li>
                            <li>We never share your data with third parties</li>
                            <li>Compliance with data protection regulations</li>
                        </ul>
                        <p style="margin-top: 15px;"><a href="/mahinzo/frontend/security.php" style="color: #f44336; font-weight: bold;">Learn more about security →</a></p>
                    </div>
                </details>
            </div>
        </div>

        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Still Have Questions?</h2>
        <div style="background: white; padding: 40px; border-radius: 8px; text-align: center;">
            <p style="color: #666; margin-bottom: 25px; font-size: 16px;">Can't find the answer you're looking for? Our customer support team is here to help!</p>
            <div style="display: flex; justify-content: center; gap: 15px; flex-wrap: wrap;">
                <a href="tel:+919962820101" style="display: inline-block; background: #4CAF50; color: white; padding: 15px 35px; border-radius: 25px; text-decoration: none; font-weight: bold;">📞 Call Us</a>
                <a href="mailto:mahinzo2026@gmail.com" style="display: inline-block; background: #2196F3; color: white; padding: 15px 35px; border-radius: 25px; text-decoration: none; font-weight: bold;">✉️ Email Us</a>
                <a href="https://wa.me/919962820101" style="display: inline-block; background: #25D366; color: white; padding: 15px 35px; border-radius: 25px; text-decoration: none; font-weight: bold;">💬 WhatsApp</a>
            </div>
        </div>

    </div>
</div>

<script>
// Add smooth scrolling to anchor links
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function (e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
