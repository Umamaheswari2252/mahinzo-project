
</main>

<footer class="mahinzo-footer">
  <div class="footer-inner">
    <!-- LOGO -->
    <div class="footer-col footer-logo">
      <div class="logo-circle">
        <img src="<?php echo BASE_PATH; ?>mahinzo.jpg" alt="Mahinzo">
      </div>
    </div>
    <!-- ADDRESS -->
    <div class="footer-col">
      <h3>Address</h3>
      <p>
        M/S. Mahin Facility Services PVT LTD<br>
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

<style>
  /* Add padding to body so content doesn't hide behind fixed footer */
  body {
    padding-bottom: 200px;
  }
  
  .mahinzo-footer {
    background: #FF8C00;
    padding: 28px 0 0 0;
    color: #fff;
    font-family: 'Times New Roman', serif;
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    z-index: 1000;
    box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
  }
  .footer-inner {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 40px;
    max-width: 1100px;
    margin: 0 auto;
    padding-bottom: 18px;
  }
  .footer-col {
    min-width: 180px;
    flex: 1 1 180px;
  }
  .footer-logo {
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .logo-circle {
    width: 80px;
    height: 80px;
    background: #fff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    margin-bottom: 10px;
  }
  .logo-circle img {
    width: 60px;
    height: 60px;
    border-radius: 50%;
    object-fit: cover;
  }
  .footer-col h3 {
    margin-bottom: 8px;
    color: #fff;
    font-size: 18px;
    font-weight: 700;
  }
  .footer-col p {
    margin: 0 0 6px 0;
    font-size: 15px;
    color: #fff;
  }
</style>

</body>
</html>
