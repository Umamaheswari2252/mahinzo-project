# 🔐 Login Creation Guide | உள்நுழைவு உருவாக்கல் வழிகாட்டி

## Overview | மொத்தம்

உங்கள் Mahinzo அமைப்பில் ஏற்கனவே **தொழில்முறை உள்நுழைவு அமைப்பு** உள்ளது! நீங்கள் code-ல் hardcode செய்ய தேவையில்லை. எல்லாம் database-driven மற்றும் எதிர்காலத்திற்கு தயாராக உள்ளது.

Your Mahinzo system already has a **professional login creation system**! You don't need to hardcode anything. Everything is database-driven and future-ready.

---

## 📋 Two Types of Users | இரண்டு வகை பயனர்கள்

### 1️⃣ Manager / Admin Login (அலுவலக பணியாளர்கள்)
- Office staff, managers, accountants, warehouse staff
- Full dashboard access with role-based permissions
- Created in: **admin_panel_users** table

### 2️⃣ Delivery Boy Login (டெலிவரி பாய்ஸ்)
- Delivery riders only
- Access only delivery dashboard
- Created in: **delivery_staff** table

---

## 🎯 How to Create Manager/Admin Login | மேலாளர் உள்நுழைவு எப்படி உருவாக்குவது

### Page Location:
```
http://localhost/mahinzo/staff_management/admin_user_management.php
```

### Steps | படிகள்:

1. **Login as Owner** (உரிமையாளராக உள்நுழையவும்)
   - Use your owner credentials

2. **Navigate to "Create Admin Login User" section**
   - Display Name: Staff member's full name (e.g., "Raja Kumar")
   - Username: Unique login username (e.g., "raja_manager")
   - Password: Secure password
   - Role: Select role (Manager, Accountant, etc.)

3. **Click "Create Login User" button**

### Example | உதாரணம்:
```
Display Name: Raja Kumar
Username: raja_manager
Password: Raja@2026
Role: Manager (with orders_view permission)
```

### After Creation:
- Raja can login at: `http://localhost/mahinzo/staff_management/admin_login.php`
- Username: raja_manager
- Password: Raja@2026
- He will be redirected to Order Management Dashboard (if he has orders_view permission)

---

## 🛵 How to Create Delivery Boy Login | டெலிவரி பாய் உள்நுழைவு எப்படி உருவாக்குவது

### Page Location:
```
http://localhost/mahinzo/staff_management/delivery_staff.php
```

### Steps | படிகள்:

1. **Click "➕ Add New Staff" button** (புதிய பணியாளரை சேர்க்கவும்)

2. **Fill Staff Details:**
   - Section 1: Personal Information (Name, Phone, Email)
   - Section 2: Address & Service Zone
   - Section 3: ID Documents
   - Section 4: Vehicle Details
   - Section 5: Work Information
   
3. **Section 6: Portal Access & Role** ⭐ IMPORTANT
   - **Role**: Select "Delivery Boy" role (with delivery permissions)
   - **Portal Login**: ✅ Check the checkbox "Enable username/password login"
   - **Login Username**: Enter unique username (e.g., "murugan_rider")
   - **Password**: Enter secure password (e.g., "Murugan@2026")

4. **Complete remaining sections and click "Add Staff"**

### Example | உதாரணம்:
```
Full Name: Murugan
Phone: 9876543210
Role: Delivery Boy (with delivery permissions)
✅ Portal Login: Enabled
Login Username: murugan_rider
Password: Murugan@2026
```

### After Creation:
- Murugan can login at: `http://localhost/mahinzo/staff_management/admin_login.php`
- Username: murugan_rider
- Password: Murugan@2026
- He will be redirected to Delivery Staff Dashboard ONLY

---

## 🔄 Editing Login Credentials | உள்நுழைவு விவரங்களை மாற்றுதல்

### For Managers (மேலாளர்களுக்கு):
- Go to: `admin_user_management.php`
- Find the user in "Admin Login Users" table
- Click Edit button
- Change username, password, or role
- Save changes

### For Delivery Boys (டெலிவரி பாய்களுக்கு):
- Go to: `delivery_staff.php`
- Click "View" or "Edit" next to the delivery boy
- Scroll to "Portal Access & Role" section
- You can:
  - ✅ Enable/Disable login (using checkbox)
  - Change login username
  - Set new password (leave blank to keep current password)
- Save changes

---

## 🎭 Role-Based Access Control | பாத்திர அடிப்படையில் அணுகல்

### Available Roles:
1. **Owner** - Full access to everything
2. **Manager** - Access to specific modules (Order Management, Reports, etc.)
3. **Delivery Boy** - Only Delivery Dashboard access
4. **Custom Roles** - You can create new roles with specific permissions

### How to Create Custom Role:
1. Go to: `admin_user_management.php`
2. Scroll to "Create Custom Role" section
3. Enter role name (e.g., "Warehouse Manager", "Accountant")
4. Enter description
5. Click "Create Role"
6. Scroll to "Role Permission Mapping"
7. Select which modules this role can access
8. Save permissions

### Permission Examples:
- **orders_view**: Can access Order Management Dashboard
- **delivery_full**: Can access Delivery Management
- **reports_access**: Can view reports
- **payments_access**: Can manage payments
- **users_manage**: Can create/edit login users

---

## ⚡ Quick Reference | விரைவு குறிப்பு

| Need to create | எதை உருவாக்க வேண்டும் | Go to page | பக்கம் |
|---------------|----------------------|------------|--------|
| Manager/Admin Login | மேலாளர் உள்நுழைவு | admin_user_management.php | ✅ |
| Delivery Boy Login | டெலிவரி பாய் உள்நுழைவு | delivery_staff.php | ✅ |
| Custom Role | தனிப்பயன் பங்கு | admin_user_management.php | ✅ |

### All users login at the SAME page:
```
http://localhost/mahinzo/staff_management/admin_login.php
```

---

## 🔒 Security Features | பாதுகாப்பு அம்சங்கள்

✅ **Password Hashing**: All passwords stored with bcrypt encryption  
✅ **Session Timeout**: Auto-logout after 30 minutes of inactivity  
✅ **Role-Based Access**: Each role has specific permissions  
✅ **Unique Usernames**: System prevents duplicate usernames  
✅ **Active/Inactive Status**: Can disable accounts without deleting  

---

## 🌐 Works on Both Platforms | இரண்டு தளங்களிலும் வேலை செய்யும்

This system works perfectly on:
- ✅ Localhost (XAMPP): `http://localhost/mahinzo/`
- ✅ Hostinger (Live): Your production domain

All paths use `BASE_PATH` constant, so no code changes needed when deploying!

---

## 📊 Database Tables | தரவுத்தள அட்டவணைகள்

### admin_panel_users (Managers/Admins)
```sql
- id
- username (unique)
- password_hash (bcrypt)
- display_name
- role_id (links to roles table)
- is_owner (1 or 0)
- is_active (1 or 0)
```

### delivery_staff (Delivery Boys)
```sql
- id
- full_name
- staff_role
- login_username (unique)
- password_hash (bcrypt)
- can_login (1 or 0)
- role_id (links to roles table)
- ... (other delivery staff fields)
```

### roles (Role definitions)
```sql
- id
- name (Owner, Manager, Delivery Boy, etc.)
- description
```

### role_permissions (What each role can access)
```sql
- id
- role_id
- permission_key (orders_view, delivery_full, etc.)
```

---

## 💡 Future-Ready Design | எதிர்கால வடிவமைப்பு

### Why this is perfect for your customers:

1. **No Code Editing Required**
   - Everything done through web interface
   - No need to touch PHP files
   
2. **Staff Changes Easy**
   - Delivery boys change? Just edit/disable their login
   - Manager leaves? Deactivate account instantly
   
3. **Scalable**
   - Add unlimited managers
   - Add unlimited delivery boys
   - Create custom roles as business grows
   
4. **Secure**
   - Passwords encrypted
   - Session management
   - Role-based access
   
5. **Audit Trail**
   - All login users stored in database
   - Can track who has access
   - Can disable without deleting

---

## 🚀 Testing Instructions | சோதனை வழிமுறைகள்

### Test Manager Login:
1. Create a manager account in `admin_user_management.php`
2. Assign "Manager" role with `orders_view` permission
3. Logout from owner account
4. Login with manager credentials at `admin_login.php`
5. Should redirect to: `order_management/dashboard.php`
6. Should NOT be able to access other modules

### Test Delivery Boy Login:
1. Create a delivery boy in `delivery_staff.php`
2. Enable "Portal Login" checkbox
3. Set username and password
4. Assign "Delivery Boy" role
5. Logout and login with delivery boy credentials
6. Should redirect to: `delivery_management/delivery_staff_dashboard.php`
7. Should NOT be able to access other pages

---

## 🆘 Common Questions | பொதுவான கேள்விகள்

### Q: எங்கே username மற்றும் password create பண்ணுவது?
**A:** Manager-க்கு: `admin_user_management.php`, Delivery Boy-க்கு: `delivery_staff.php`

### Q: Can I create multiple managers?
**A:** Yes! Create unlimited manager accounts with different permissions.

### Q: What if a delivery boy leaves?
**A:** Go to `delivery_staff.php`, edit the staff, uncheck "Portal Login" checkbox. Login disabled!

### Q: Can I change passwords later?
**A:** Yes! Edit the user and set a new password anytime.

### Q: Do I need different login pages for different roles?
**A:** No! All users (Owner, Manager, Delivery Boy) login at the SAME page: `admin_login.php`

### Q: Will this work on Hostinger?
**A:** Yes! 100% compatible. Uses BASE_PATH for portability.

---

## 📝 Summary | சுருக்கம்

✅ Manager logins → `admin_user_management.php`  
✅ Delivery Boy logins → `delivery_staff.php`  
✅ All login at → `admin_login.php`  
✅ Roles & Permissions → Fully customizable  
✅ Future-ready → Database-driven, not hardcoded  
✅ Secure → Password encryption, session timeout  
✅ Portable → Works on localhost AND Hostinger  

**No code changes needed!** Your customers can manage everything through the web interface! 🎉

---

## 📞 Quick Start Checklist

- [ ] Access `admin_user_management.php` as Owner
- [ ] Create first Manager account with username/password
- [ ] Assign Manager role with `orders_view` permission
- [ ] Test Manager login at `admin_login.php`
- [ ] Access `delivery_staff.php`
- [ ] Add new delivery boy with personal details
- [ ] Enable "Portal Login" checkbox
- [ ] Set login username and password
- [ ] Test Delivery Boy login at `admin_login.php`
- [ ] Verify 30-minute session timeout works
- [ ] Verify role-based access restrictions work

**Done! Your login system is ready for production use!** 🚀
