<?php
/**
 * Simple Address Section for Profile.php
 * Embeds addresses.php in iframe for seamless in-page management
 * 
 * Usage: Include this file in profile.php where addresses section should be
 */
?>

<section id="addresses" class="profile-section">
    <div class="profile-section-header">
        <h3><i class="fa-solid fa-location-dot"></i> Delivery Addresses</h3>
        <p>Manage all your delivery addresses - Home, Work or any custom location</p>
    </div>

    <div class="profile-card">
        <iframe src="addresses.php?embed=1&v=<?= time() ?>" style="width: 100%; min-height: 700px; border: none; border-radius: 12px;" id="addresses-iframe"></iframe>
    </div>
</section>
