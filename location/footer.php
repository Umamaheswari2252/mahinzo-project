<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
/**
 * Location Module — Shared Footer
 * Theme: Mahinzo Purple + Orange
 */
?>

</div> <!-- page-container -->
</div> <!-- lm-wrapper -->

<footer class="mahinzo-footer">
  <div class="footer-inner">

    <!-- LOGO -->
    <div class="footer-col footer-logo">
      <div class="logo-circle">
        <img src="<?php echo BASE_PATH; ?>location/mahinzo.jpg" alt="Mahinzo">
      </div>
    </div>

    <!-- ADDRESS -->
    <div class="footer-col">
      <h3>Address</h3>
      <p>
        M/S. Mahin Retails PVT LTD<br>
        No 23A, Old Busstand Road,<br>
        Opp MMS Transport,<br>
        Aruppukottai – 626101
      </p>
    </div>

    <!-- NEED HELP -->
    <div class="footer-col">
      <h3>Need Help</h3>
      <p>📞 9962820101, 9629223169</p>
      <p>✉️ mahinzo2026@gmail.com</p>
    </div>

    <!-- SOCIAL -->
    <div class="footer-col">
      <h3>Social Media</h3>
      <p>Facebook</p>
      <p>Instagram</p>
    </div>

  </div>
</footer>

<script src="/assets/vendor/bootstrap.bundle.min.js"></script>

<style>

/* ===============================
   SAFE GLOBAL RESET
   =============================== */

html, body {
  margin: 0;
  padding: 0;
}

/* ===============================
   FOOTER DESIGN
   =============================== */

.mahinzo-footer {
  background:#FF8C00;
  padding: 28px 0 18px 0;
  color: #fff;
  font-family: 'Times New Roman', serif;
  position: relative;
  width: 100%;
  margin-top: 40px;
}

/* Footer container */

.footer-inner {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 40px;
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 20px;
}

.footer-col {
  min-width: 180px;
  flex: 1 1 180px;
}

/* Logo */

.footer-logo {
  display: flex;
  align-items: center;
  justify-content: center;
}

.logo-circle {
  width: 120px;
  height: 120px;
  background: #fff;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.logo-circle img {
  width: 100px;
  height: 100px;
  border-radius: 50%;
  object-fit: cover;
}

/* Text */

.footer-col h3 {
  margin-bottom: 8px;
  font-size: 18px;
  font-weight: 700;
}

.footer-col p {
  margin: 0 0 6px 0;
  font-size: 15px;
}

/* Mobile */

@media (max-width: 768px) {
  .footer-inner {
    gap: 25px;
    text-align: center;
  }

  .footer-col {
    flex: 1 1 100%;
  }
}

</style>