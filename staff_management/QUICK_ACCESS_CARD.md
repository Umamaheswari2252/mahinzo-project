# 🎯 Quick Access Card | விரைவு அணுகல் அட்டை

---

## 🔐 Login Creation System - Quick Reference

### Where to Create Logins? | எங்கே உருவாக்குவது?

```
┌─────────────────────────────────────────────────────────────┐
│                                                             │
│  👔 MANAGER / ADMIN LOGIN                                   │
│  ─────────────────────────────────────────────────────────  │
│  Page: admin_user_management.php                            │
│  URL:  /staff_management/admin_user_management.php          │
│                                                             │
│  What you need:                                             │
│  ✓ Display Name (e.g., Raja Kumar)                         │
│  ✓ Username (e.g., raja_manager)                           │
│  ✓ Password (secure password)                              │
│  ✓ Role (Manager with orders_view permission)              │
│                                                             │
│  After login → Goes to: Order Management Dashboard          │
│                                                             │
└─────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────┐
│                                                             │
│  🛵 DELIVERY BOY LOGIN                                      │
│  ─────────────────────────────────────────────────────────  │
│  Page: delivery_staff.php                                   │
│  URL:  /staff_management/delivery_staff.php                 │
│                                                             │
│  What you need:                                             │
│  ✓ Full Name (e.g., Murugan)                               │
│  ✓ Phone & Address                                         │
│  ✓ Vehicle Details                                         │
│  ✓ Portal Login: ☑ ENABLE checkbox                         │
│  ✓ Login Username (e.g., murugan_rider)                    │
│  ✓ Password (secure password)                              │
│  ✓ Role: Delivery Boy                                      │
│                                                             │
│  After login → Goes to: Delivery Staff Dashboard            │
│                                                             │
└─────────────────────────────────────────────────────────────┘
```

---

## 🚪 Where Everyone Logs In | எல்லோரும் எங்கே உள்நுழைகிறார்கள்

```
┌─────────────────────────────────────────────────────────────┐
│                                                             │
│  🔑 SINGLE LOGIN PAGE FOR ALL USERS                         │
│  ═══════════════════════════════════════════════════════    │
│                                                             │
│  URL: /staff_management/admin_login.php                     │
│                                                             │
│  ┌───────────────────────────────────────────────────────┐ │
│  │                                                       │ │
│  │   Owner          → Full Access                       │ │
│  │   Manager        → Order Management Dashboard        │ │
│  │   Delivery Boy   → Delivery Staff Dashboard          │ │
│  │   Custom Roles   → Based on assigned permissions     │ │
│  │                                                       │ │
│  └───────────────────────────────────────────────────────┘ │
│                                                             │
│  System automatically redirects based on role!              │
│                                                             │
└─────────────────────────────────────────────────────────────┘
```

---

## ⚡ 3-Step Process | 3 படி செயல்முறை

### For Manager | மேலாளருக்கு:

```
Step 1: Go to admin_user_management.php
        ↓
Step 2: Fill form (Display Name, Username, Password, Role)
        ↓
Step 3: Click "Create Login User"
        ↓
   ✅ DONE! Manager can now login!
```

### For Delivery Boy | டெலிவரி பாய்க்கு:

```
Step 1: Go to delivery_staff.php → Click "Add New Staff"
        ↓
Step 2: Fill all sections (Personal, Address, Vehicle, Work Info)
        ↓
Step 3: In "Portal Access & Role" section:
        - ☑ Check "Enable portal login"
        - Enter Login Username
        - Enter Password
        - Select "Delivery Boy" role
        ↓
Step 4: Click "Add Staff"
        ↓
   ✅ DONE! Delivery Boy can now login!
```

---

## 🎭 Role & Access Matrix | பங்கு மற்றும் அணுகல் அட்டவணை

```
┌──────────────────┬────────────────────────────────────────────┐
│ ROLE             │ CAN ACCESS                                 │
├──────────────────┼────────────────────────────────────────────┤
│ Owner            │ ✅ Everything (All modules)                │
├──────────────────┼────────────────────────────────────────────┤
│ Manager          │ ✅ Order Management Dashboard              │
│ (orders_view)    │ ✅ View/Edit Orders                        │
│                  │ ❌ Other modules (unless given permission) │
├──────────────────┼────────────────────────────────────────────┤
│ Delivery Boy     │ ✅ Delivery Staff Dashboard ONLY           │
│                  │ ❌ Cannot access any other page            │
├──────────────────┼────────────────────────────────────────────┤
│ Custom Roles     │ ✅ Based on assigned permissions           │
│                  │    (Configure in admin_user_management.php)│
└──────────────────┴────────────────────────────────────────────┘
```

---

## 🔒 Security Features Active | பாதுகாப்பு அம்சங்கள்

```
✅ Password Encryption (bcrypt)
✅ 30-Minute Session Timeout (Auto-logout)
✅ Role-Based Access Control (RBAC)
✅ Unique Username Validation
✅ Enable/Disable Accounts (No deletion needed)
✅ Localhost + Hostinger Compatible
```

---

## 📱 Mobile-Friendly Cheat Sheet

```
╔═══════════════════════════════════════════════════════════╗
║                                                           ║
║  NEED TO:              GO TO:                             ║
║  ─────────             ──────                             ║
║                                                           ║
║  Create Manager        admin_user_management.php          ║
║  Create Delivery Boy   delivery_staff.php                 ║
║  Edit Login            Same pages above                   ║
║  Create Custom Role    admin_user_management.php          ║
║  Set Permissions       admin_user_management.php          ║
║                                                           ║
║  Login Page (ALL):     admin_login.php                    ║
║                                                           ║
╚═══════════════════════════════════════════════════════════╝
```

---

## 🆘 Troubleshooting | பிழை திருத்தம்

```
Problem: Manager can't login
Solution: 
  1. Check username/password correct
  2. Check account is Active (not disabled)
  3. Check role has permissions assigned

Problem: Delivery boy accessing wrong page
Solution: 
  1. Verify role is "Delivery Boy" (not Manager)
  2. Check "Portal Login" is enabled
  3. Clear browser cache and re-login

Problem: Forgot password
Solution:
  1. Owner/Admin can reset in respective pages
  2. Edit user and set new password

Problem: Session timeout too fast/slow
Solution:
  1. Configured at 30 minutes
  2. To change: Edit STAFF_SESSION_TIMEOUT in staff_auth.php
```

---

## 📞 Contact Flow for End Users

### For Your Customers (Future Users):

```
┌──────────────────────────────────────────────────────────┐
│                                                          │
│  "I need to add a new delivery boy"                     │
│   ↓                                                      │
│  1. Login as Owner/Manager                              │
│  2. Go to Staff Management → Delivery Staff             │
│  3. Click "+ Add New Staff"                             │
│  4. Fill details + Enable Portal Login                  │
│  5. Save                                                │
│   ↓                                                      │
│  ✅ New delivery boy can login immediately!             │
│                                                          │
└──────────────────────────────────────────────────────────┘

┌──────────────────────────────────────────────────────────┐
│                                                          │
│  "A delivery boy left the job"                          │
│   ↓                                                      │
│  1. Go to Staff Management → Delivery Staff             │
│  2. Find the delivery boy                               │
│  3. Edit → Uncheck "Portal Login"                       │
│  4. OR Set Status = "Inactive"                          │
│  5. Save                                                │
│   ↓                                                      │
│  ✅ Login disabled! Account remains for history.        │
│                                                          │
└──────────────────────────────────────────────────────────┘
```

---

## 🎓 Training Script for New Users

```
Script to explain to your customers:
───────────────────────────────────────────────────────────

"உங்கள் Mahinzo system-ல இரண்டு வகை login இருக்கு:

1️⃣ Office Staff/Manager-க்கு:
   - Staff Management → Admin User Management-க்கு போங்க
   - Username, password குடுத்து role select பண்ணுங்க
   - அவங்க order management dashboard-ஐ மட்டும் பார்க்க முடியும்

2️⃣ Delivery Boy-க்கு:
   - Staff Management → Delivery Staff-க்கு போங்க
   - Add New Staff click பண்ணுங்க
   - எல்லா details-யும் fill பண்ணுங்க
   - Portal Login checkbox-ஐ ✅ tick பண்ணுங்க
   - Username மற்றும் password குடுங்க
   - அவங்க delivery dashboard மட்டும் access பண்ண முடியும்

எல்லோரும் same login page-ல தான் login பண்ணுவாங்க!
System automatic-ஆ சரியான page-க்கு அனுப்பிடும்!"
```

---

## 💾 Backup Reminder

```
⚠️ IMPORTANT: Database-Driven System

All login data stored in:
  - admin_panel_users (Managers)
  - delivery_staff (Delivery Boys)
  - roles (Role definitions)
  - role_permissions (Access control)

✅ Backup these tables regularly!
✅ No code changes = Easy to maintain
✅ Easy to migrate to new server
```

---

## 🎉 Success Indicators

```
Your system is working if:

☑ Manager logs in → Goes to order_management/dashboard.php
☑ Delivery boy logs in → Goes to delivery_staff_dashboard.php
☑ Manager cannot access delivery dashboard
☑ Delivery boy cannot access order management
☑ Session expires after 30 minutes of inactivity
☑ Wrong credentials show error message
☑ Works on both localhost and Hostinger
```

---

**Print this card and keep it handy! Share with your customers for easy reference!** 🖨️

**இந்த கார்டை print பண்ணி வெச்சுக்கோங்க! உங்க customers-க்கு share பண்ணுங்க!** 📋
