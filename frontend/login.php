<?php
require_once __DIR__ . '/includes/config.php';

function resolve_login_redirect_target(?string $candidate, string $default = 'index.php'): string
{
    $candidate = trim((string) $candidate);

    if ($candidate === '' || preg_match('/^(?:https?:)?\/\//i', $candidate) || str_starts_with($candidate, '/')) {
        return $default;
    }

    $parts = parse_url($candidate);
    if ($parts === false) {
        return $default;
    }

    $path = trim((string) ($parts['path'] ?? ''));
    if ($path === '' || strpos($path, '..') !== false || !preg_match('/^[A-Za-z0-9._-]+\.php$/', $path)) {
        return $default;
    }

    $query = isset($parts['query']) && $parts['query'] !== '' ? '?' . $parts['query'] : '';
    return $path . $query;
}

$requested_redirect = isset($_GET['redirect'])
    ? resolve_login_redirect_target($_GET['redirect'])
    : resolve_login_redirect_target($_SESSION['login_redirect_url'] ?? '');

if (isset($_GET['redirect'])) {
    if ($requested_redirect === 'index.php') {
        unset($_SESSION['login_redirect_url']);
    } else {
        $_SESSION['login_redirect_url'] = $requested_redirect;
    }
}

$redirect_after_login = $_SESSION['login_redirect_url'] ?? $requested_redirect;
$login_notice = isset($_GET['message']) && $_GET['message'] !== ''
    ? $_GET['message']
    : (isset($_GET['from']) && $_GET['from'] === 'cart_checkout'
        ? 'Please login to continue to checkout.'
        : '');

// If already logged in, redirect to target page
if (isset($_SESSION['user_id'])) {
    $redirect_target = $redirect_after_login !== '' ? $redirect_after_login : 'index.php';
    unset($_SESSION['login_redirect_url']);
    header('Location: ' . $redirect_target);
    exit;
}

include __DIR__ . '/includes/header.php';
?>

<style>
    * {
    font-family: "Times New Roman", Times, serif;
}
.login-container {
    max-width: 450px;
    margin: 50px auto;
    padding: 20px;
}

.auth-card {
    background: white;
    padding: 40px;
    border-radius: 16px;
    box-shadow: 0 8px 30px rgba(0,0,0,0.12);
    border: 1px solid #E5E7EB;
}

.form-title {
    font-size: 28px;
    margin-bottom: 8px;
    color: #1F2937;
    font-weight: 700;
    text-align: center;
}

.form-subtitle {
    color: #6B7280;
    font-size: 14px;
    margin-bottom: 30px;
    text-align: center;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #374151;
    font-size: 14px;
}

.form-group label i {
    color: var(--brand-orange);
    margin-right: 6px;
}

.form-group input {
    width: 100%;
    padding: 14px 16px;
    border: 2px solid #E5E7EB;
    border-radius: 10px;
    font-size: 16px;
    font-family: inherit;
    transition: all 0.3s ease;
    box-sizing: border-box;
}

.form-group input:focus {
    outline: none;
    border-color: var(--brand-orange);
    box-shadow: 0 0 0 4px rgba(247, 148, 29, 0.1);
}

.form-group small {
    display: block;
    margin-top: 6px;
    color: #6B7280;
    font-size: 12px;
}

@keyframes slideDown {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.alert {
    padding: 14px 16px;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
    display: flex;
    align-items: center;
    gap: 10px;
    animation: slideDown 0.3s ease;
}

.alert-error {
    background: #FEE2E2;
    color: #991B1B;
    border-left: 4px solid #DC2626;
}

.alert-success {
    background: #D1FAE5;
    color: #065F46;
    border-left: 4px solid #10B981;
}

.alert-info {
    background: #EFF6FF;
    color: #1D4ED8;
    border-left: 4px solid #3B82F6;
}

.btn-primary {
    width: 100%;
    padding: 15px;
    background: linear-gradient(135deg, var(--brand-orange) 0%, #E67E0D 100%);
    color: white;
    border: none;
    border-radius: 10px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    font-family: inherit;
    box-shadow: 0 4px 12px rgba(247, 148, 29, 0.3);
}

.btn-primary:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(247, 148, 29, 0.4);
}

.btn-primary:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.btn-primary i {
    margin-right: 8px;
}

.btn-secondary {
    background: linear-gradient(135deg, #6B21A8 0%, #7C3AED 100%);
}

.btn-tertiary {
    background: linear-gradient(135deg, #64748b 0%, #475569 100%);
}

.info-box {
    margin-top: 24px;
    padding: 16px;
    background: linear-gradient(135deg, #FFF8EE 0%, #fcf9f6 100%);
    border-radius: 8px;
    border-left: 4px solid var(--brand-purple);
    text-align: center;
}

.info-box p {
    color: #4B5563;
    font-size: 13px;
    margin: 0;
    line-height: 1.6;
}


.login-hero {
    text-align: center;
    margin-bottom: 30px;
    margin-left: 300px;
    margin-right: 300px;
    padding: 30px 20px;
    background: linear-gradient(135deg, var(--brand-purple) 0%, #6B21A8 100%);
    border-radius: 16px;
    box-shadow: 0 10px 30px rgba(83, 8, 98, 0.2);
}

.login-hero h1 {
    font-size: 32px;
    color: white;
    margin-bottom: 10px;
    font-weight: 700;
}

.login-hero p {
    color: rgba(255, 255, 255, 0.9);
    font-size: 16px;
    margin: 0;
}

/* First Time User Popup */
.popup-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.6);
    z-index: 9999;
    animation: fadeIn 0.3s ease;
}

.popup-container {
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    padding: 40px;
    border-radius: 16px;
    box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
    max-width: 450px;
    width: 90%;
    animation: popIn 0.4s ease;
    z-index: 10000;
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

@keyframes popIn {
    from {
        opacity: 0;
        transform: translate(-50%, -40%);
    }
    to {
        opacity: 1;
        transform: translate(-50%, -50%);
    }
}

.popup-title {
    font-size: 24px;
    color: #1F2937;
    margin-bottom: 10px;
    font-weight: 700;
    text-align: center;
}

.popup-subtitle {
    color: #6B7280;
    font-size: 14px;
    margin-bottom: 25px;
    text-align: center;
}

@media (max-width: 768px) {
    .login-container {
        padding: 16px;
    }
    
    .auth-card {
        padding: 30px 20px;
    }
    
    .login-hero h1 {
        font-size: 24px;
    }
    
    .popup-container {
        padding: 30px 20px;
    }
}
</style>

<div class="login-hero">
    <h1>🛒 Welcome to Mahinzo</h1>
    <p>Your trusted online grocery store</p>
</div>

<div class="login-container">
    <div class="auth-card">
        <h2 class="form-title">Login with Mobile</h2>
        <p class="form-subtitle">Enter your mobile number to receive OTP</p>
        
        <div id="alert-container">
            <?php if ($login_notice !== ''): ?>
                <div class="alert alert-info">
                    <i class="fa-solid fa-circle-info"></i>
                    <span><?= htmlspecialchars($login_notice) ?></span>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Step 1: Enter Mobile Number -->
        <div id="mobile-step">
            <form id="mobile-form">
                <div class="form-group">
                    <label for="login-mobile">
                        <i class="fa-solid fa-mobile-screen-button"></i> Mobile Number
                    </label>
                    <input 
                        type="tel" 
                        id="login-mobile" 
                        name="mobile" 
                        placeholder="Enter your 10-digit mobile number"
                        required
                        pattern="[6-9][0-9]{9}"
                        maxlength="10"
                        autofocus
                    >
                    <small>
                        <i class="fa-solid fa-info-circle"></i> 
                        We'll send an OTP to verify your number
                    </small>
                </div>
                
                <button type="submit" class="btn-primary" id="send-otp-btn">
                    <i class="fa-solid fa-paper-plane"></i> Send OTP
                </button>
            </form>
        </div>
        
        <!-- Step 2: Enter OTP -->
        <div id="otp-step" style="display: none;">
            <form id="otp-form">
                <div class="form-group">
                    <label for="login-otp">
                        <i class="fa-solid fa-key"></i> Enter OTP
                    </label>
                    <input 
                        type="text" 
                        id="login-otp" 
                        name="otp" 
                        placeholder="Enter 6-digit OTP"
                        required
                        pattern="[0-9]{6}"
                        maxlength="6"
                        autocomplete="off"
                    >
                    <small>
                        <i class="fa-solid fa-clock"></i> 
                        OTP expires in <span id="otp-timer" style="font-weight: bold; color: #065F46;">2:00</span>
                    </small>
                </div>
                
                <input type="hidden" id="otp-mobile" name="mobile">
                
                <button type="submit" class="btn-primary" id="verify-otp-btn">
                    <i class="fa-solid fa-check-circle"></i> Verify & Continue
                </button>
                
                <button type="button" class="btn-primary btn-secondary" id="resend-otp-btn" 
                        style="margin-top: 10px;">
                    <i class="fa-solid fa-rotate-right"></i> Resend OTP
                </button>
                
                
            </form>
        </div>
        
        <div class="info-box">
            <p>
                <i class="fa-solid fa-shield-halved"></i>
                <strong>100% Secure:</strong> Your mobile number is safe with us.
            </p>
        </div>
    </div>
</div>

<!-- First Time User Popup -->
<div class="popup-overlay" id="first-time-popup">
    <div class="popup-container">
        <h2 class="popup-title">👋 Welcome!</h2>
        <p class="popup-subtitle">Complete your profile to continue</p>
        
        <form id="first-time-form" method="post" action="javascript:void(0);">
            <div class="form-group">
                <label for="user-name">
                    <i class="fa-solid fa-user"></i> Full Name
                </label>
                <input 
                    type="text" 
                    id="user-name" 
                    name="name" 
                    placeholder="Enter your full name"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label for="user-email">
                    <i class="fa-solid fa-envelope"></i> Email Address
                </label>
                <input
                    type="email"
                    id="user-email"
                    name="email"
                    placeholder="Enter your email address"
                    autocomplete="email"
                >
                <!-- <small>
                    <i class="fa-solid fa-info-circle"></i>
                    Optional. If you add it now, we'll save it to your profile automatically.
                </small> -->
            </div>
            
            <div class="form-group">
                <label for="user-dob">
                    <i class="fa-solid fa-cake-candles"></i> Date of Birth
                </label>
                <input 
                    type="date" 
                    id="user-dob" 
                    name="dob" 
                    required
                    max="<?= date('Y-m-d', strtotime('-13 years')) ?>"
                >
                <small>
                    <i class="fa-solid fa-info-circle"></i> 
                    You must be at least 13 years old
                </small>
            </div>
            
            <input type="hidden" id="first-time-mobile" name="mobile">
            
            <button type="submit" class="btn-primary" id="save-profile-btn">
                <i class="fa-solid fa-check-circle"></i> Complete Registration
            </button>
        </form>
    </div>
</div>

<script>
// Wait for DOM to be fully loaded
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM fully loaded - initializing login page...');
    
// ==================== VARIABLES ====================
let otpTimer = null;
const DEFAULT_OTP_EXPIRY_SECONDS = 120;
let otpTimeLeft = DEFAULT_OTP_EXPIRY_SECONDS;
let currentMobile = '';

// ==================== MOBILE NUMBER INPUT ====================
const loginMobileInput = document.getElementById('login-mobile');
if (loginMobileInput) {
    loginMobileInput.addEventListener('input', function(e) {
        this.value = this.value.replace(/[^0-9]/g, '');
        if (this.value.length > 10) {
            this.value = this.value.slice(0, 10);
        }
    });
}

// ==================== SEND OTP ====================
const mobileForm = document.getElementById('mobile-form');
if (mobileForm) {
    mobileForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const mobile = loginMobileInput.value.trim();
    
    if (!/^[6-9]\d{9}$/.test(mobile)) {
        showAlert('error', 'Please enter a valid 10-digit mobile number starting with 6-9');
        return;
    }
    
    const sendBtn = document.getElementById('send-otp-btn');
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Sending OTP...';
    
    fetch('ajax/send_otp.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'mobile=' + encodeURIComponent(mobile)
    })
    .then(response => response.json())
    .then(data => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Send OTP';
        
        if (data.success) {
            currentMobile = mobile;
            document.getElementById('otp-mobile').value = mobile;
            
            showAlert('success', data.message + (data.otp ? ' (OTP: ' + data.otp + ')' : ''));
            
            document.getElementById('mobile-step').style.display = 'none';
            document.getElementById('otp-step').style.display = 'block';
            
            const expiresIn = Number.parseInt(data.expires_in, 10);
            startOtpTimer(Number.isFinite(expiresIn) && expiresIn > 0 ? expiresIn : DEFAULT_OTP_EXPIRY_SECONDS);
            document.getElementById('login-otp').focus();
        } else {
            showAlert('error', data.message);
        }
    })
    .catch(error => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '<i class="fa-solid fa-paper-plane"></i> Send OTP';
        showAlert('error', 'Network error. Please check your connection.');
        console.error('Error:', error);
    });
});
} // End mobile-form check

// ==================== OTP INPUT ====================
const otpInput = document.getElementById('login-otp');
if (otpInput) {
    otpInput.addEventListener('input', function(e) {
        this.value = this.value.replace(/[^0-9]/g, '');
        if (this.value.length > 6) {
            this.value = this.value.slice(0, 6);
        }
    });
}

// ==================== VERIFY OTP ====================
const otpForm = document.getElementById('otp-form');
if (otpForm) {
    otpForm.addEventListener('submit', function(e) {
    e.preventDefault();
    
    const otp = otpInput.value.trim();
    const mobile = document.getElementById('otp-mobile').value;
    
    if (otp.length !== 6) {
        showAlert('error', 'Please enter a 6-digit OTP');
        return;
    }
    
    const verifyBtn = document.getElementById('verify-otp-btn');
    verifyBtn.disabled = true;
    verifyBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Verifying...';
    
    fetch('ajax/verify_otp.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'mobile=' + encodeURIComponent(mobile) + '&otp=' + encodeURIComponent(otp)
    })
    .then(response => response.json())
    .then(data => {
        verifyBtn.disabled = false;
        verifyBtn.innerHTML = '<i class="fa-solid fa-check-circle"></i> Verify & Continue';
        
        if (data.success) {
            stopOtpTimer();
            
            // Check if first-time user
            if (data.is_new_user) {
                // Show first-time user popup
                document.getElementById('first-time-mobile').value = mobile;
                document.getElementById('first-time-popup').style.display = 'block';
                document.getElementById('user-name').focus();
            } else {
                // Existing user - redirect
                showAlert('success', 'Login successful!');
                setTimeout(() => {
                    window.location.href = data.redirect || 'index.php';
                }, 1000);
            }
        } else {
            showAlert('error', data.message);
        }
    })
    .catch(error => {
        verifyBtn.disabled = false;
        verifyBtn.innerHTML = '<i class="fa-solid fa-check-circle"></i> Verify & Continue';
        showAlert('error', 'Network error. Please try again.');
        console.error('Error:', error);
    });
});
} // End otp-form check

// ==================== RESEND OTP ====================
const resendOtpBtn = document.getElementById('resend-otp-btn');
if (resendOtpBtn) {
    resendOtpBtn.addEventListener('click', function() {
    const sendBtn = this;
    sendBtn.disabled = true;
    sendBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Resending...';
    
    fetch('ajax/send_otp.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'mobile=' + encodeURIComponent(currentMobile)
    })
    .then(response => response.json())
    .then(data => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Resend OTP';
        
        if (data.success) {
            showAlert('success', data.message + (data.otp ? ' (OTP: ' + data.otp + ')' : ''));
            
            const expiresIn = Number.parseInt(data.expires_in, 10);
            startOtpTimer(Number.isFinite(expiresIn) && expiresIn > 0 ? expiresIn : DEFAULT_OTP_EXPIRY_SECONDS);
            
            otpInput.value = '';
            otpInput.focus();
        } else {
            showAlert('error', data.message);
        }
    })
    .catch(error => {
        sendBtn.disabled = false;
        sendBtn.innerHTML = '<i class="fa-solid fa-rotate-right"></i> Resend OTP';
        showAlert('error', 'Network error. Please try again.');
    });
});
} // End resend-otp-btn check

// ==================== CHANGE MOBILE ====================
const changeMobileBtn = document.getElementById('change-mobile-btn');
if (changeMobileBtn) {
    changeMobileBtn.addEventListener('click', function() {
        document.getElementById('mobile-step').style.display = 'block';
        document.getElementById('otp-step').style.display = 'none';
        if (loginMobileInput) loginMobileInput.value = '';
        if (otpInput) otpInput.value = '';
        stopOtpTimer();
        clearAlerts();
        if (loginMobileInput) loginMobileInput.focus();
    });
}

// ==================== FIRST TIME USER FORM ====================
console.log('Attaching first-time-form event listener...');

const firstTimeForm = document.getElementById('first-time-form');
if (firstTimeForm) {
    console.log('First-time-form found!');
    firstTimeForm.addEventListener('submit', function(e) {
        e.preventDefault();
        console.log('Form submitted!');
        
        const name = document.getElementById('user-name').value.trim();
        const email = document.getElementById('user-email').value.trim();
        const dob = document.getElementById('user-dob').value;
        const mobile = document.getElementById('first-time-mobile').value;
        
        console.log('Form data:', { name, email, dob, mobile });
        
        if (!name || !dob) {
            alert('Please fill all required fields');
            return;
        }

        if (email !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            alert('Please enter a valid email address');
            return;
        }
        
        const saveBtn = document.getElementById('save-profile-btn');
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Saving...';
        
        console.log('Sending AJAX request...');
        
        fetch('ajax/save_first_time_user.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: `mobile=${encodeURIComponent(mobile)}&name=${encodeURIComponent(name)}&email=${encodeURIComponent(email)}&dob=${encodeURIComponent(dob)}`
        })
        .then(async response => {
            const rawResponse = await response.text();
            console.log('Response received:', response);
            console.log('Registration raw response:', rawResponse);

            let data;
            try {
                data = JSON.parse(rawResponse);
            } catch (parseError) {
                throw new Error(rawResponse.trim() === '' ? 'Empty response from server.' : 'Server returned an invalid response.');
            }

            if (!response.ok) {
                throw new Error(data.message || 'Server error. Please try again.');
            }

            return data;
        })
        .then(data => {
            console.log('Response data:', data);
            if (data.success) {
                const redirectUrl = typeof data.redirect === 'string' && data.redirect.trim() !== ''
                    ? data.redirect.trim()
                    : 'index.php';

                saveBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Redirecting...';
                window.location.replace(redirectUrl);
            } else {
                saveBtn.disabled = false;
                saveBtn.innerHTML = '<i class="fa-solid fa-check-circle"></i> Complete Registration';
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('AJAX Error:', error);
            saveBtn.disabled = false;
            saveBtn.innerHTML = '<i class="fa-solid fa-check-circle"></i> Complete Registration';
            alert(error.message || 'Network error. Please try again.');
        });
    });
} else {
    console.error('First-time-form NOT found!');
}

// Add direct button click handler as backup
const saveProfileBtn = document.getElementById('save-profile-btn');
if (saveProfileBtn) {
    console.log('Save profile button found, adding click listener');
    saveProfileBtn.addEventListener('click', function(e) {
        console.log('Button clicked directly!');
    });
} else {
    console.error('Save profile button NOT found!');
}

// ==================== OTP TIMER ====================
function startOtpTimer(durationSeconds = DEFAULT_OTP_EXPIRY_SECONDS) {
    stopOtpTimer();
    otpTimeLeft = durationSeconds;
    updateTimerDisplay();
    
    otpTimer = setInterval(() => {
        otpTimeLeft--;
        updateTimerDisplay();
        
        if (otpTimeLeft <= 0) {
            stopOtpTimer();
            showAlert('error', 'OTP expired. Please request a new one.');
        }
    }, 1000);
}

function stopOtpTimer() {
    if (otpTimer) {
        clearInterval(otpTimer);
        otpTimer = null;
    }
}

function updateTimerDisplay() {
    const minutes = Math.floor(otpTimeLeft / 60);
    const seconds = otpTimeLeft % 60;
    const display = `${minutes}:${seconds.toString().padStart(2, '0')}`;
    
    const timerElement = document.getElementById('otp-timer');
    if (timerElement) {
        timerElement.textContent = display;
        
        if (otpTimeLeft < 60) {
            timerElement.style.color = '#DC2626';
        } else {
            timerElement.style.color = '#065F46';
        }
    }
}

// ==================== ALERT FUNCTIONS ====================
function showAlert(type, message) {
    const container = document.getElementById('alert-container');
    const alertClass = type === 'error' ? 'alert-error' : 'alert-success';
    const icon = type === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check';
    
    container.innerHTML = `
        <div class="alert ${alertClass}">
            <i class="fa-solid ${icon}"></i>
            <span>${message}</span>
        </div>
    `;
    
    setTimeout(() => {
        if (type === 'error') {
            clearAlerts();
        }
    }, 5000);
}

function clearAlerts() {
    const container = document.getElementById('alert-container');
    if (container) {
        container.innerHTML = '';
    }
}

}); // End DOMContentLoaded
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
<style>
    @media (max-width: 600px) {
    .login-hero {
        margin: 15px;
        padding: 20px 12px;
        border-radius: 12px;
    }

    .login-hero h1 {
        font-size: 20px;
    }

    .login-hero p {
        font-size: 13px;
    }
    .login-container {   
    margin: 15px auto;
}
.form-group input {
    font-size: 14px;
}
}
@media (min-width: 600px) and (max-width: 1024px) {
    .login-hero {
        margin: 20px auto;
        padding: 25px 20px;
        max-width: 700px;
        width: calc(100% - 40px);
        border-radius: 14px;
    }

    .login-hero h1 {
        font-size: 24px;
    }

    .login-hero p {
        font-size: 15px;
    }
}
 @media (max-width: 400px) {
        .form-group input {
        font-size: 14px;
    }
    .login-container {
        padding: 2px;
    }
    .form-title {
    font-size: 26px;
    }
    .login-hero {
        margin: 3px;
    }
            }
</style>
