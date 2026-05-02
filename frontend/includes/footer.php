</main>

<footer class="mahinzo-footer">
    <div class="footer-top">
        <div class="footer-inner">
            <div class="footer-col footer-brand">
                <div class="logo-row">
                        <img src="<?= base_url('includes/frontenn.png') ?>" alt="Mahinzo">
                    
                    
                </div>
                <p class="footer-desc">
                    Your trusted neighborhood marketplace for fresh groceries, 
                    daily essentials, and quality products from local shops. 
                    Shop from the comfort of your home with fast delivery, 
                    best prices, and quality guarantee. Supporting local businesses, 
                    serving your community.
                </p>
            </div>


            <div class="footer-col footer-links">
                <h3>Quick Links</h3>
                <ul class="footer-list">
                    <li><a href="<?= base_url('index.php') ?>">Home</a></li>
                    <li><a href="<?= base_url('products.php') ?>">Shop Now</a></li>
                    <li><a href="<?= base_url('products.php?type=featured') ?>">Featured Products</a></li>
                    <li><a href="<?= base_url('products.php?type=offers') ?>">Special Offers</a></li>
                    <li><a href="<?= base_url('cart.php') ?>">My Cart</a></li>
                    <li><a href="<?= base_url('wishlist.php') ?>">Wishlist</a></li>
                </ul>
            </div>

            <div class="footer-col footer-links">
                <h3>Customer Service</h3>
                <ul class="footer-list">
                    <li><a href="<?= base_url('contact.php') ?>">Contact Us</a></li>
                    <li><a href="<?= base_url('faq.php') ?>">FAQ & Help</a></li>
                    <li><a href="<?= base_url('track-order.php') ?>">Track Your Order</a></li>
                    <li><a href="<?= base_url('shipping.php') ?>">Shipping Info</a></li>
                    <li><a href="<?= base_url('refund.php') ?>">Returns & Refunds</a></li>
                    <li><a href="<?= base_url('contact.php') ?>">Bulk Orders</a></li>
                </ul>
            </div>

            <div class="footer-col footer-links">
                <h3>About Mahinzo</h3>
                <ul class="footer-list">
                    <li><a href="<?= base_url('about.php') ?>">About Us</a></li>
                    <li><a href="<?= base_url('how-it-works.php') ?>">How It Works</a></li>
                    <li><a href="<?= base_url('become-seller.php') ?>">Become a Seller</a></li>
                    <li><a href="<?= base_url('careers.php') ?>">Careers</a></li>
                    <li><a href="<?= base_url('press.php') ?>">Press & Media</a></li>
                    <li><a href="<?= base_url('blog.php') ?>">Blog</a></li>
                </ul>
            </div>

            <div class="footer-col footer-links">
                <h3>Legal & Policies</h3>
                <ul class="footer-list">
                    <li><a href="<?= base_url('privacy.php') ?>">Privacy Policy</a></li>
                    <li><a href="<?= base_url('terms.php') ?>">Terms & Conditions</a></li>
                    <li><a href="<?= base_url('refund.php') ?>">Cancellation & Refund</a></li>
                    <li><a href="<?= base_url('shipping.php') ?>">Shipping Policy</a></li>
                    <li><a href="<?= base_url('security.php') ?>">Security & Fraud</a></li>
                </ul>
            </div>

       
            </div>
        </div>
    </div>

    <div class="footer-bottom">
        <div class="footer-bottom-inner">
            <div class="footer-payments">
                <span style="font-weight: 600; margin-right: 8px;">We Accept:</span>
                
                <span>📱 UPI</span>
                <span>💳 RuPay</span>
               
            </div>
            <div class="footer-copy">
               
                Copy Rights @ Mahin Retails Private Limited. 
            </div>
            <div class="footer-social">
                <a href="https://www.facebook.com/profile.php?id=61573827652024" target="_blank" aria-label="Facebook" title="Follow us on Facebook">
                    <i class="fa-brands fa-facebook-f"></i>
                </a>
                <a href="https://www.instagram.com/mahinzo_25/" target="_blank" aria-label="Instagram" title="Follow us on Instagram">
                    <i class="fa-brands fa-instagram"></i>
                </a>
            
                <a href="https://wa.me/919962820101" target="_blank" aria-label="WhatsApp" title="Chat on WhatsApp">
                    <i class="fa-brands fa-whatsapp"></i>
                </a>
            </div>
        </div>
    </div>
</footer>
<script>
(function () {
    const pageLoader = document.getElementById("page-loader");
    const body = document.body;
    const minVisibleMs = 520;
    const maxInitialLoaderMs = 2200;
    const initialRenderAt = window.performance && typeof window.performance.now === "function"
        ? window.performance.now()
        : Date.now();
    let hideTimer = null;
    let failSafeTimer = null;

    if (!pageLoader || !body) {
        return;
    }

    let isLoaderHidden = false;

    function setLoaderState(hidden) {
        isLoaderHidden = hidden;
        body.classList.toggle("page-loading", !hidden);
        body.classList.toggle("page-ready", hidden);
        pageLoader.classList.toggle("is-hidden", hidden);
        pageLoader.setAttribute("aria-hidden", hidden ? "true" : "false");

        if (!hidden) {
            document.getElementById("global-loader")?.classList.remove("active");
        }

        window.dispatchEvent(new CustomEvent(hidden ? "page-loader-hidden" : "page-loader-shown"));
    }

    function showPageLoader() {
        if (hideTimer) {
            window.clearTimeout(hideTimer);
            hideTimer = null;
        }

        setLoaderState(false);
    }

    function hidePageLoader(immediate) {
        if (hideTimer) {
            window.clearTimeout(hideTimer);
        }

        if (failSafeTimer) {
            window.clearTimeout(failSafeTimer);
            failSafeTimer = null;
        }

        const now = window.performance && typeof window.performance.now === "function"
            ? window.performance.now()
            : Date.now();
        const elapsed = now - initialRenderAt;
        const remaining = immediate ? 0 : Math.max(0, minVisibleMs - elapsed);

        hideTimer = window.setTimeout(function () {
            if (!isLoaderHidden) {
                setLoaderState(true);
            }
            hideTimer = null;
        }, remaining);
    }

    if (document.readyState === "complete" || document.readyState === "interactive") {
        hidePageLoader(false);
    } else {
        document.addEventListener("DOMContentLoaded", function () {
            hidePageLoader(false);
        }, { once: true });
    }

    failSafeTimer = window.setTimeout(function () {
        hidePageLoader(true);
    }, maxInitialLoaderMs);

    window.addEventListener("pageshow", function (event) {
        hidePageLoader(!!event.persisted);
    });

    window.addEventListener("error", function () {
        hidePageLoader(true);
    });

    window.addEventListener("unhandledrejection", function () {
        hidePageLoader(true);
    });

    window.addEventListener("beforeunload", function () {
        showPageLoader();
    });
})();
</script>

</body>
<style>
    @media (max-width:600px){

.footer-inner{
display:grid;
grid-template-columns:repeat(4,1fr); /* 4 columns */
gap:12px;
padding:0 10px;
}

/* brand section full width */

.footer-brand{
grid-column:1 / -1;
margin-bottom:10px;
}

/* text size reduce */

.footer-col h3{
font-size:13px;
margin-bottom:6px;
}

.footer-list a{
font-size:11px;
line-height:1.4;
}

.footer-list li{
margin-bottom:3px;
}
.logo-row img{
height:40px;
width:auto;
}


.footer-social {
    display: flex;
    justify-content: center;  /* 👈 right side ku push pannum */
    align-items: center;
    width: 100%;
}
.footer-payments{
    display: flex;
    justify-content: center;  /* 👈 right side ku push pannum */
    align-items: center;
    width: 100%;
}
.footer-copy{
     display: flex;
    justify-content: center;  /* 👈 right side ku push pannum */
    align-items: center;
    width: 100%;
}
}
@media (min-width:601px) and (max-width:900px){
.footer-inner{
display:grid;
grid-template-columns:repeat(4,1fr); /* 4 columns */
gap:12px;
padding:0 10px;
}

/* brand section full width */

.footer-brand{
grid-column:1 / -1;
margin-bottom:10px;
}

/* text size reduce */

.footer-col h3{
font-size:13px;
margin-bottom:6px;
}

.footer-list a{
font-size:11px;
line-height:1.4;
}

.footer-list li{
margin-bottom:3px;
}
.logo-row img{
height:40px;
width:auto;
}
}
</style>
</html>
