<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/email_helper.php';

$success = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $message = trim($_POST['message'] ?? '');
    
    if ($name && $phone && $email && $subject && $message) {
        try {
            // Save to database
            $stmt = $pdo->prepare("
                INSERT INTO contact_messages (name, phone, email, subject, message, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$name, $phone, $email, $subject, $message]);
            
            // Send email notification using PHPMailer
            $emailSent = sendContactEmail('mahinzo2026@gmail.com', $name, $phone, $email, $subject, $message);
            
            if ($emailSent) {
                $success = "Thank you! Your message has been sent successfully. We'll get back to you soon.";
            } else {
                $success = "Thank you! Your message has been saved. We'll get back to you soon.";
            }
            
            // Clear form data
            $_POST = [];
            
        } catch (Exception $e) {
            $error = "Sorry, there was an error sending your message. Please try again or contact us directly.";
        }
    } else {
        $error = "Please fill in all required fields.";
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
.contact-page {
    max-width: 1200px;
    margin: 40px auto;
    padding: 0 20px;
}
.cont{
    background: white;
    padding: 40px;
    border-radius: 8px;
}

@media (min-width: 300px) and (max-width: 600px) {
    .contact-page {
        margin: 6px auto 18px !important;
        padding: 0 12px !important;
    }

    .contact-page__title {
        font-size: 26px !important;
        margin-bottom: 12px !important;
        line-height: 1.2 !important;
    }

    .contact-page__subtitle {
        margin-bottom: 20px !important;
        font-size: 15px !important;
        line-height: 1.6 !important;
    }

    .contact-page__panel {
        padding: 18px 14px !important;
        border-radius: 16px !important;
    }

    .contact-page__alert {
        padding: 14px 12px !important;
        margin-bottom: 18px !important;
        font-size: 14px !important;
    }

    .contact-page__hero {
        padding: 24px 18px !important;
        margin-bottom: 24px !important;
        border-radius: 18px !important;
    }

    .contact-page__hero h2 {
        font-size: 20px !important;
        line-height: 1.25 !important;
        margin-bottom: 12px !important;
    }

    .contact-page__hero p {
        font-size: 15px !important;
        line-height: 1.7 !important;
    }

    .contact-page__cards {
        grid-template-columns: 1fr !important;
        gap: 16px !important;
        margin-bottom: 24px !important;
    }

    .contact-card {
        padding: 22px 16px !important;
        border-radius: 16px !important;
    }

    .contact-card__icon,
    .contact-card > div:first-child {
        font-size: 40px !important;
        margin-bottom: 12px !important;
        line-height: 1 !important;
    }

    .contact-card h3 {
        font-size: 18px !important;
        margin-bottom: 12px !important;
    }

    .contact-card p {
        font-size: 14px !important;
        line-height: 1.6 !important;
    }

    .contact-card a {
        font-size: 15px !important;
        line-height: 1.6 !important;
    }

    .contact-card__phone {
        font-size: 17px !important;
    }

    .contact-section-title {
        font-size: 22px !important;
        margin-top: 24px !important;
        margin-bottom: 16px !important;
        line-height: 1.25 !important;
    }

    .contact-page__office-card,
    .contact-page__form-card,
    .contact-page__bulk-card,
    .contact-page__social-card {
        padding: 18px 14px !important;
        border-radius: 16px !important;
        margin-bottom: 24px !important;
    }

    .contact-page__office-grid {
        grid-template-columns: 1fr !important;
        gap: 16px !important;
    }

    .contact-page__map-box {
        padding: 16px !important;
        border-radius: 14px !important;
    }

    .contact-page__map-icon {
        font-size: 60px !important;
        margin-bottom: 8px !important;
    }

    .contact-page__form {
        max-width: none !important;
    }

    .contact-page__form-grid {
        grid-template-columns: 1fr !important;
        gap: 16px !important;
        margin-bottom: 16px !important;
    }

    .contact-page__field {
        margin-bottom: 16px !important;
    }

    .contact-page__field label {
        margin-bottom: 6px !important;
        font-size: 14px !important;
    }

    .contact-page input,
    .contact-page select,
    .contact-page textarea {
        width: 100% !important;
        padding: 12px 14px !important;
        font-size: 16px !important;
        box-sizing: border-box !important;
    }

    .contact-page textarea {
        min-height: 120px !important;
    }

    .contact-page__submit-btn {
        width: 100% !important;
        padding: 14px 18px !important;
        border-radius: 14px !important;
    }

    .contact-page__bulk-actions {
        display: flex !important;
        flex-direction: column !important;
        gap: 10px !important;
    }

    .contact-page__bulk-actions a {
        width: 100% !important;
        margin-right: 0 !important;
        text-align: center !important;
        box-sizing: border-box !important;
    }

    .contact-page__quick-grid {
        grid-template-columns: 1fr !important;
        gap: 14px !important;
        margin-bottom: 24px !important;
    }

    .contact-page__quick-link {
        padding: 20px 16px !important;
        border-radius: 16px !important;
    }

    .contact-page__social-links {
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 12px !important;
    }

    .contact-page__social-links a {
        width: 100% !important;
        justify-content: center !important;
        box-sizing: border-box !important;
    }

    .contact-page__footer-cta {
        margin-top: 24px !important;
        padding: 24px 18px !important;
        border-radius: 18px !important;
    }

    .contact-page__footer-cta h2 {
        font-size: 24px !important;
        line-height: 1.25 !important;
        margin-bottom: 12px !important;
    }

    .contact-page__footer-cta p {
        font-size: 15px !important;
        line-height: 1.7 !important;
    }
}

@media (max-width: 380px) {
    .contact-page {
        padding: 0 0px !important;
    }

    .contact-page__panel,
    .contact-page__office-card,
    .contact-page__form-card,
    .contact-page__bulk-card,
    .contact-page__social-card {
        padding: 16px 12px !important;
    }

    .contact-card {
        padding: 20px 14px !important;
    }

    .contact-page__hero {
        padding: 22px 14px !important;
    }
    .cont{
        background: white;
        padding: 0px;
        border-radius: 8px;
}
    .contact-page input{
        font-size:10px;
    }
    }

</style>

<div class="contact-page" style="max-width: 1200px; margin: 40px auto; padding: 0 20px;">
    <h1 class="contact-page__title" style="font-size: 32px; margin-bottom: 20px; color: #333;">Contact Us</h1>
    <p class="contact-page__subtitle" style="color: #666; margin-bottom: 30px; font-size: 18px;"><em>We're here to help! Get in touch with us</em></p>

    <div class="contact-page__panel" style="background: #f9f9f9; padding: 30px; border-radius: 8px; line-height: 1.8;">
        
        <?php if ($success): ?>
        <div class="contact-page__alert" style="background: #d4edda; border: 2px solid #c3e6cb; color: #155724; padding: 20px; border-radius: 8px; margin-bottom: 30px; text-align: center;">
            <strong>✅ <?= htmlspecialchars($success) ?></strong>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="contact-page__alert" style="background: #f8d7da; border: 2px solid #f5c6cb; color: #721c24; padding: 20px; border-radius: 8px; margin-bottom: 30px; text-align: center;">
            <strong>❌ <?= htmlspecialchars($error) ?></strong>
        </div>
        <?php endif; ?>
        
        <div class="contact-page__hero" style="background: linear-gradient(135deg, #4CAF50 0%, #45a049 100%); padding: 40px; border-radius: 12px; color: white; margin-bottom: 40px; text-align: center;">
            <h2 style="font-size: 28px; margin-top: 0; color: white; margin-bottom: 15px;">Get In Touch With Mahinzo</h2>
            <p style="font-size: 16px; margin-bottom: 0;">Have a question, concern, or feedback? We'd love to hear from you!</p>
        </div>

        <div class="contact-page__cards" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 30px; margin-bottom: 40px;">
            
            <!-- Contact Card 1 -->
            <div class="contact-card" style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; border-top: 4px solid #4CAF50;">
                <div style="font-size: 48px; margin-bottom: 15px;">📞</div>
                <h3 style="color: #4CAF50; margin-bottom: 15px; font-size: 20px;">Call Us</h3>
                <p style="color: #666; margin-bottom: 12px; font-size: 14px;">Mon-Sat: 9:00 AM - 7:00 PM</p>
                <p style="margin: 0;">
                    <a class="contact-card__phone" href="tel:+919962820101" style="color: #4CAF50; font-weight: bold; font-size: 18px; text-decoration: none; display: block; margin-bottom: 8px;">9962 820 101</a>
                    <a class="contact-card__phone" href="tel:+919629223169" style="color: #4CAF50; font-weight: bold; font-size: 18px; text-decoration: none; display: block;">9629 223 169</a>
                </p>
            </div>

            <!-- Contact Card 2 -->
            <div class="contact-card" style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; border-top: 4px solid #2196F3;">
                <div style="font-size: 48px; margin-bottom: 15px;">✉️</div>
                <h3 style="color: #2196F3; margin-bottom: 15px; font-size: 20px;">Email Us</h3>
                <p style="color: #666; margin-bottom: 12px; font-size: 14px;">We'll respond within 24 hours</p>
                <p style="margin: 0;">
                    <a href="mailto:mahinzo2026@gmail.com" style="color: #2196F3; font-weight: bold; font-size: 16px; text-decoration: none; word-break: break-all;">mahinzo2026@gmail.com</a>
                </p>
            </div>

            <!-- Contact Card 3 -->
            <div class="contact-card" style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); text-align: center; border-top: 4px solid #25D366;">
                <div style="font-size: 48px; margin-bottom: 15px;">💬</div>
                <h3 style="color: #25D366; margin-bottom: 15px; font-size: 20px;">WhatsApp</h3>
                <p style="color: #666; margin-bottom: 12px; font-size: 14px;">Quick chat support</p>
                <p style="margin: 0;">
                    <a href="https://wa.me/919962820101" style="color: #25D366; font-weight: bold; font-size: 16px; text-decoration: none;">Chat with us on WhatsApp</a>
                </p>
            </div>

        </div>

        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Visit Our Office</h2>
        <div style="background: white; padding: 30px; border-radius: 8px; margin-bottom: 30px;">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px;">
                <div>
                    <h3 style="color: #4CAF50; margin-top: 0;">Mahin Facility Services Pvt Ltd</h3>
                    <p style="margin-bottom: 12px; color: #666; line-height: 2;">
                        <strong>📍 Address:</strong><br>
                        No 23A, Old Busstand Road<br>
                        Opp MMP Transport<br>
                        Aruppukottai, Virudhunagar<br>
                        Tamil Nadu - 626101
                    </p>
                 
                </div>
                <div style="background: #e8f5e9; padding: 20px; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                    <div style="text-align: center;">
                        <div style="font-size: 80px; margin-bottom: 10px;">🗺️</div>
                        <p style="margin: 0; color: #4CAF50; font-weight: bold;">Get Directions</p>
                        <p style="margin: 8px 0 0 0; font-size: 14px; color: #666;">Navigate to our office</p>
                    </div>
                </div>
            </div>
        </div>

        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Send Us a Message</h2>
        <div class="cont">
            <form method="post" style="max-width: 800px; margin: 0 auto;">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label style="display: block; margin-bottom: 8px; color: #666; font-weight: bold;">Full Name *</label>
                        <input type="text" name="name" required value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" style="width: 100%; padding: 12px 15px; border: 2px solid #ddd; border-radius: 5px; font-size: 14px; box-sizing: border-box;" placeholder="Enter your full name">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 8px; color: #666; font-weight: bold;">Phone Number *</label>
                        <input type="tel" name="phone" required value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" style="width: 100%; padding: 12px 15px; border: 2px solid #ddd; border-radius: 5px; font-size: 14px; box-sizing: border-box;" placeholder="Enter your phone number">
                    </div>
                </div>
                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px; color: #666; font-weight: bold;">Email Address *</label>
                    <input type="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" style="width: 100%; padding: 12px 15px; border: 2px solid #ddd; border-radius: 5px; font-size: 14px; box-sizing: border-box;" placeholder="Enter your email address">
                </div>
                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px; color: #666; font-weight: bold;">Subject *</label>
                    <select name="subject" required style="width: 100%; padding: 12px 15px; border: 2px solid #ddd; border-radius: 5px; font-size: 14px; box-sizing: border-box;">
                        <option value="">Select a topic</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Order Related' ? 'selected' : '' ?>>Order Related</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Payment Issue' ? 'selected' : '' ?>>Payment Issue</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Product Quality' ? 'selected' : '' ?>>Product Quality</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Delivery Issue' ? 'selected' : '' ?>>Delivery Issue</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Bulk Order Inquiry' ? 'selected' : '' ?>>Bulk Order Inquiry</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Become a Seller' ? 'selected' : '' ?>>Become a Seller</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Technical Support' ? 'selected' : '' ?>>Technical Support</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Feedback/Suggestions' ? 'selected' : '' ?>>Feedback/Suggestions</option>
                        <option <?= ($_POST['subject'] ?? '') === 'Other' ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px; color: #666; font-weight: bold;">Message *</label>
                    <textarea name="message" required rows="6" style="width: 100%; padding: 12px 15px; border: 2px solid #ddd; border-radius: 5px; font-size: 14px; box-sizing: border-box; resize: vertical;" placeholder="Tell us how we can help you..."><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
                </div>
                <div style="text-align: center;">
                    <button type="submit" style="padding: 15px 50px; background: #4CAF50; color: white; border: none; border-radius: 25px; font-size: 16px; font-weight: bold; cursor: pointer;">Send Message</button>
                </div>
            </form>
        </div>

        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Bulk Orders & Corporate Inquiries</h2>
        <div style="background: #e3f2fd; padding: 30px; border-radius: 8px; border-left: 4px solid #2196F3;">
            <h3 style="margin-top: 0; color: #2196F3;">Special Pricing for Bulk Orders</h3>
            <p style="color: #666; margin-bottom: 15px; line-height: 1.8;">Planning an event, party, or need supplies for your office? We offer special discounts and flexible delivery options for bulk orders and corporate accounts.</p>
            <p style="color: #666; margin-bottom: 15px;"><strong>Benefits of Bulk Ordering with Mahinzo:</strong></p>
            <ul style="margin-left: 20px; color: #666; line-height: 2;">
                <li>Discounted pricing on large quantity orders</li>
                <li>Dedicated account manager</li>
                <li>Customized delivery schedules</li>
                <li>Invoice and credit options for corporate clients</li>
                <li>Priority customer support</li>
            </ul>
            <p style="margin-top: 20px; margin-bottom: 0;">
                <a href="tel:+919962820101" style="display: inline-block; background: #2196F3; color: white; padding: 12px 30px; border-radius: 25px; text-decoration: none; font-weight: bold; margin-right: 10px;">📞 Call for Bulk Orders</a>
                <a href="mailto:mahinzo2026@gmail.com?subject=Bulk Order Inquiry" style="display: inline-block; background: white; color: #2196F3; border: 2px solid #2196F3; padding: 12px 30px; border-radius: 25px; text-decoration: none; font-weight: bold;">✉️ Email Us</a>
            </p>
        </div>

        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Quick Help</h2>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
            <a href="/mahinzo/frontend/track-order.php" style="background: white; padding: 25px; border-radius: 8px; text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: center; border-top: 3px solid #4CAF50;">
                <div style="font-size: 40px; margin-bottom: 10px;">📦</div>
                <h3 style="color: #4CAF50; margin: 0 0 8px 0; font-size: 18px;">Track Your Order</h3>
                <p style="margin: 0; color: #666; font-size: 14px;">Check order status</p>
            </a>
            <a href="/mahinzo/frontend/faq.php" style="background: white; padding: 25px; border-radius: 8px; text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: center; border-top: 3px solid #2196F3;">
                <div style="font-size: 40px; margin-bottom: 10px;">❓</div>
                <h3 style="color: #2196F3; margin: 0 0 8px 0; font-size: 18px;">FAQ & Help</h3>
                <p style="margin: 0; color: #666; font-size: 14px;">Find quick answers</p>
            </a>
            <a href="/mahinzo/frontend/refund.php" style="background: white; padding: 25px; border-radius: 8px; text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: center; border-top: 3px solid #FF9800;">
                <div style="font-size: 40px; margin-bottom: 10px;">🔄</div>
                <h3 style="color: #FF9800; margin: 0 0 8px 0; font-size: 18px;">Returns & Refunds</h3>
                <p style="margin: 0; color: #666; font-size: 14px;">Return policy info</p>
            </a>
            <a href="/mahinzo/frontend/shipping.php" style="background: white; padding: 25px; border-radius: 8px; text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,0.1); text-align: center; border-top: 3px solid #9C27B0;">
                <div style="font-size: 40px; margin-bottom: 10px;">🚚</div>
                <h3 style="color: #9C27B0; margin: 0 0 8px 0; font-size: 18px;">Shipping Info</h3>
                <p style="margin: 0; color: #666; font-size: 14px;">Delivery details</p>
            </a>
        </div>

        <h2 style="font-size: 24px; margin-top: 40px; margin-bottom: 20px; color: #4CAF50;">Follow Us on Social Media</h2>
        <div style="background: white; padding: 30px; border-radius: 8px; text-align: center;">
            <p style="margin-bottom: 20px; color: #666;">Stay connected and get the latest updates, offers, and news!</p>
            <div style="display: flex; justify-content: center; gap: 15px; flex-wrap: wrap;">
                <a href="#" style="display: inline-flex; align-items: center; gap: 10px; padding: 12px 25px; background: #4267B2; color: white; text-decoration: none; border-radius: 25px; font-weight: bold;">
                    <i class="fab fa-facebook-f"></i> Facebook
                </a>
                <a href="#" style="display: inline-flex; align-items: center; gap: 10px; padding: 12px 25px; background: linear-gradient(45deg, #405DE6, #E1306C); color: white; text-decoration: none; border-radius: 25px; font-weight: bold;">
                    <i class="fab fa-instagram"></i> Instagram
                </a>
                <a href="#" style="display: inline-flex; align-items: center; gap: 10px; padding: 12px 25px; background: #1DA1F2; color: white; text-decoration: none; border-radius: 25px; font-weight: bold;">
                    <i class="fab fa-twitter"></i> Twitter
                </a>
                <a href="https://wa.me/919962820101" style="display: inline-flex; align-items: center; gap: 10px; padding: 12px 25px; background: #25D366; color: white; text-decoration: none; border-radius: 25px; font-weight: bold;">
                    <i class="fab fa-whatsapp"></i> WhatsApp
                </a>
            </div>
        </div>

        <div style="margin-top: 40px; padding: 30px; background: linear-gradient(135deg, #4CAF50 0%, #45a049 100%); border-radius: 12px; text-align: center; color: white;">
            <h2 style="font-size: 28px; margin-top: 0; color: white; margin-bottom: 15px;">We're Here to Help!</h2>
            <p style="font-size: 16px; margin-bottom: 0;">Your satisfaction is our priority. Don't hesitate to reach out with any questions or concerns.</p>
        </div>

    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
