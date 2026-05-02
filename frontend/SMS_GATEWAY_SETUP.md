# SMS Gateway Setup Guide - Mahinzo OTP System

## 🚀 Quick Start (Testing Mode - இப்போதைக்கு இதை use பண்ணுங்க)

**Current Status:** System is in **TESTING MODE** ✅  
OTP will be displayed on screen (no real SMS sent). This is perfect for development!

**No configuration needed right now** - just test the login system.

---

## 📱 Production Setup (Real SMS - Production-க்கு)

When you're ready to go live, choose one of these SMS providers:

### **Option 1: MSG91 (Recommended for India) ⭐**

**Why MSG91?**
- Most popular in India
- Reliable delivery
- Good price (₹0.15 - ₹0.25 per SMS)
- Easy to integrate

**Setup Steps:**
1. **Sign up:** https://msg91.com/signup
2. **Verify your number** and complete KYC
3. **Get API Key:**
   - Go to Dashboard → API
   - Copy your Auth Key
4. **Create OTP Template:**
   - Go to SMS → Templates
   - Create template: "Your Mahinzo OTP is ##OTP##. Valid for 5 minutes."
   - Get Template ID after approval
5. **Update Config:**
   ```php
   // In frontend/includes/sms_config.php
   define('SMS_PROVIDER', 'msg91');
   define('MSG91_AUTH_KEY', 'YOUR_AUTH_KEY_HERE');
   define('MSG91_SENDER_ID', 'MHINZO');
   ```

**Cost:** ₹500 minimum recharge, ~₹0.20 per OTP SMS

---

### **Option 2: Fast2SMS (Budget Option) 💰**

**Why Fast2SMS?**
- FREE tier available (limited)
- Instant activation
- Good for startups
- Indian company

**Setup Steps:**
1. **Sign up:** https://www.fast2sms.com/register
2. **Get FREE credits** - 50 SMS free on signup
3. **Get API Key:**
   - Dashboard → Developer API → API Key
4. **Update Config:**
   ```php
   // In frontend/includes/sms_config.php
   define('SMS_PROVIDER', 'fast2sms');
   define('FAST2SMS_API_KEY', 'YOUR_API_KEY_HERE');
   ```

**Cost:** FREE for testing (50 SMS), then ₹0.18 per SMS

---

### **Option 3: Twilio (International) 🌍**

**Why Twilio?**
- Most reliable globally
- Great documentation
- Works in all countries

**Setup Steps:**
1. **Sign up:** https://www.twilio.com/try-twilio
2. **Get $15 free credits**
3. **Get Credentials:**
   - Account SID
   - Auth Token
   - Twilio Phone Number
4. **Install SDK:**
   ```bash
   cd c:\xampp\htdocs\mahinzo
   composer require twilio/sdk
   ```
5. **Update Config:**
   ```php
   define('SMS_PROVIDER', 'twilio');
   define('TWILIO_SID', 'YOUR_SID');
   define('TWILIO_TOKEN', 'YOUR_TOKEN');
   define('TWILIO_NUMBER', '+1234567890');
   ```

**Cost:** $15 free credit, then $0.0075 per SMS to India

---

### **Option 4: TextLocal (India) 🇮🇳**

**Why TextLocal?**
- Established in India
- Good delivery rates
- Bulk SMS features

**Setup Steps:**
1. **Sign up:** https://www.textlocal.in/signup/
2. **Get API Key** from Dashboard
3. **Update Config:**
   ```php
   define('SMS_PROVIDER', 'textlocal');
   define('TEXTLOCAL_API_KEY', 'YOUR_API_KEY');
   define('TEXTLOCAL_SENDER', 'MHINZO');
   ```

**Cost:** ₹250 minimum recharge, ~₹0.20 per SMS

---

## 🔧 Configuration File Location

File: `frontend/includes/sms_config.php`

### Testing Mode (Current - Default):
```php
define('SMS_PROVIDER', 'testing');
```
- OTP shown on screen
- No SMS sent
- Perfect for development

### Production Mode (When ready):
```php
define('SMS_PROVIDER', 'msg91'); // or fast2sms, twilio, textlocal
```
- Real SMS sent
- OTP not shown on screen
- Production ready

---

## 📝 Step-by-Step Activation (When Going Live)

### For MSG91 (Recommended):

1. **Sign up & Add Money:**
   ```
   https://msg91.com → Sign Up → Add ₹500
   ```

2. **Get Sender ID Approved:**
   - Request sender ID: "MHINZO" (6 chars)
   - Upload business documents
   - Wait 1-2 days for approval

3. **Create OTP Template:**
   - Go to: SMS → Templates → Add Template
   - Template Type: OTP
   - Message: "Your Mahinzo OTP is ##OTP##. Valid for 5 minutes. - MAHINZO"
   - Submit for approval (24-48 hours)

4. **Update Config File:**
   ```php
   // Open: frontend/includes/sms_config.php
   
   define('SMS_PROVIDER', 'msg91');
   define('MSG91_AUTH_KEY', 'paste_your_auth_key_here');
   define('MSG91_SENDER_ID', 'MHINZO');
   ```

5. **Update send_sms_msg91 function:**
   ```php
   // In sms_config.php, line 60
   'template_id' => 'YOUR_TEMPLATE_ID', // Replace with actual template ID
   ```

6. **Test:**
   - Go to login page
   - Enter mobile number
   - Check if SMS received
   - Enter OTP and login

---

## 🧪 Testing Current System (Without SMS)

**Current setup works perfectly for testing:**

1. Go to: `http://localhost/mahinzo/frontend/login.php`
2. Register with any mobile number
3. Login → Enter mobile → Send OTP
4. **OTP will appear on screen** in green message
5. Copy OTP and enter it
6. Login successful! ✅

**No network error** - system is working, just in testing mode.

---

## ❓ FAQ

**Q: Why am I getting "Network error"?**
A: Check these:
- Is XAMPP MySQL running?
- Is `user_otps` table created? (Run the SQL file)
- Is your mobile number registered?
- Check browser console for errors (F12)

**Q: When should I add real SMS?**
A: Only when you're ready to launch. Testing mode is perfect for development.

**Q: Which SMS provider is cheapest?**
A: Fast2SMS for small scale (₹0.18/SMS), MSG91 for medium-large scale (₹0.20/SMS with better reliability)

**Q: Do I need to pay now?**
A: **NO!** Testing mode is free and works perfectly for development.

**Q: How to switch to production?**
A: Just change one line in `sms_config.php`:
```php
define('SMS_PROVIDER', 'msg91'); // Change from 'testing' to your provider
```

---

## 🔍 Troubleshooting

### Error: "Network error. Please try again"

**Check 1:** Database table exists?
```sql
SHOW TABLES LIKE 'user_otps';
```

**Check 2:** User registered?
```sql
SELECT * FROM users WHERE phone = '9876543210';
```

**Check 3:** Browser console (F12 → Console tab)
- Any JavaScript errors?
- Any AJAX errors?

**Check 4:** PHP errors
- Check: `c:\xampp\apache\logs\error.log`

### Error: "Mobile number not registered"
- Register first using the Register tab
- Make sure phone number saved correctly

### OTP not displaying (Testing mode)
- Should see message: "Testing Mode - OTP: 123456"
- If not visible, check browser console
- Verify `SMS_PROVIDER` is set to 'testing'

---

## 📞 Contact & Support

For SMS gateway specific issues:
- **MSG91:** support@msg91.com
- **Fast2SMS:** https://www.fast2sms.com/contact
- **Twilio:** https://support.twilio.com/
- **TextLocal:** https://www.textlocal.in/contact

---

## ✅ Summary

**Right Now (Testing):**
✅ System is working  
✅ OTP displayed on screen  
✅ No cost, perfect for development  
✅ Already configured in `testing` mode

**For Production (Later):**
1. Choose SMS provider (MSG91 recommended)
2. Sign up and get API keys
3. Update `sms_config.php` with credentials
4. Change `SMS_PROVIDER` to your chosen provider
5. Test with your real mobile number
6. Go live! 🚀

---

**Current Configuration Location:**
```
c:\xampp\htdocs\mahinzo\frontend\includes\sms_config.php
```

**No action needed right now!** System is ready to test. 🎉
