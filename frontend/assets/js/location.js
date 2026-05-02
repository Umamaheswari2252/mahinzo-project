/**
 * =====================================================
 * MAHINZO LOCATION SELECTOR - PROFESSIONAL VERSION
 * Real E-commerce Level Automatic Location Detection
 * =====================================================
 * 
 * Features:
 * - Automatic GPS location detection
 * - Detailed address display (street, area, city)
 * - Polygon boundary verification
 * - IP-based fallback
 * - Confirmation popup
 * - Manual search & select
 */

class LocationSelector {
    constructor() {
        this.locations = [];
        this.searchResults = [];
        this.modalOverlay = null;
        this.isDetecting = false;
        this.activeSearchToken = 0;
        this.init();
    }

    init() {
        // Hide any leftover location popup if user already selected a location
        this.hidePendingPopupIfSelected();
        // Check if location is already set in session
        this.checkLocationStatus();
    }

    checkLocationStatus() {
        const locationSet = document.body.dataset.locationSet === 'true';

        if (locationSet) {
            this.syncHeaderLocation();
            return;
        }

        const localLocationSet = localStorage.getItem('mahinzo_location_selected') === 'true';
        const cookieLocationSet = this.getCookie('mahinzo_location_selected') === 'true';

        if (localLocationSet || cookieLocationSet) {
            if (!localLocationSet && cookieLocationSet) {
                // Use cookie location immediately if localStorage is not available
                const cookieLocation = this.getCookie('mahinzo_user_location') || '';
                const cookieAddress = this.getCookie('mahinzo_user_address') || '';
                const cookieLat = this.getCookie('mahinzo_user_lat') || '';
                const cookieLng = this.getCookie('mahinzo_user_lng') || '';
                if (cookieLocation) {
                    localStorage.setItem('mahinzo_location_selected', 'true');
                    localStorage.setItem('mahinzo_user_location', cookieLocation);
                    if (cookieAddress) {
                        localStorage.setItem('mahinzo_user_address', cookieAddress);
                    }
                    if (cookieLat && cookieLng) {
                        localStorage.setItem('mahinzo_user_lat', cookieLat);
                        localStorage.setItem('mahinzo_user_lng', cookieLng);
                    }
                }
            }

            this.restoreLocationFromStorage().then((restored) => {
                if (!restored) {
                    this.clearStoredLocation();
                    this.autoDetectLocation();
                }
            });
            return;
        }

        // Auto-detect location on first visit
        this.autoDetectLocation();
    }

    /* ========================================
       AUTO LOCATION DETECTION (PRIORITY 1)
       Automatically detect on page load
    ======================================== */
    async autoDetectLocation() {
        
        if (this.isDetecting) return;
        this.isDetecting = false;
        
        // Skip auto-detection and show manual location picker directly
        this.createModal();
        this.fetchLocations();
    }

    /* ========================================
       GPS POSITION (PROMISE WRAPPER)
    ======================================== */
    getPosition(options = {}) {
        return new Promise((resolve, reject) => {
            navigator.geolocation.getCurrentPosition(resolve, reject, {
                enableHighAccuracy: true,
                timeout: options.timeout || 10000,
                maximumAge: 0,
                ...options
            });
        });
    }

    /* ========================================
       CHECK SERVICE AREA & SHOW CONFIRMATION
    ======================================== */
    async checkServiceAreaAndConfirm(lat, lng) {
        
        try {
            // Get detailed address from reverse geocoding
            const addressInfo = await this.reverseGeocode(lat, lng);
            
            // Check if location is in service area
            const serviceCheck = await fetch(BASE_CONFIG.ajax('check_service_area.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    lat: lat,
                    lng: lng,
                    address: addressInfo.displayName
                })
            });
            
            const serviceData = await serviceCheck.json();
            
            // Always show detected location confirmation with full address
            // Extract city name from address
            const address = addressInfo.address || {};
            const city = address.city || address.town || address.village || address.state_district || 'Your Area';
            
            // Show confirmation popup with detected address (regardless of service availability)
            this.showLocationConfirmation({
                location: serviceData.available ? serviceData.location : city,
                locationId: serviceData.location_id || 0,
                address: addressInfo,
                lat: lat,
                lng: lng,
                distanceKm: serviceData.distance_km,
                checkMethod: serviceData.check_method,
                available: serviceData.available,
                serviceData: serviceData
            });
            
        } catch (error) {
            console.error('Service check error:', error);
            // Fallback to manual selection
            this.createModal();
            this.fetchLocations();
        }
    }

    /* ========================================
       LOCATION CONFIRMATION POPUP
       Like Swiggy/Zomato style
    ======================================== */
    showLocationConfirmation(data) {
        
        // Determine service status message
        const serviceStatusHTML = data.available !== false
            ? `<div class="service-status-badge" style="background: #D1FAE5; color: #065F46; padding: 10px; border-radius: 8px; margin: 15px 0; border: 1px solid #10B981;">
                   <i class="fa-solid fa-circle-check"></i>
                   <span style="font-weight: 500; margin-left: 8px;">We deliver to your area</span>
               </div>`
            : `<div class="service-status-badge" style="background: #FEF3C7; color: #92400E; padding: 10px; border-radius: 8px; margin: 15px 0; border: 1px solid #F59E0B;">
                   <i class="fa-solid fa-circle-info"></i>
                   <span style="font-weight: 500; margin-left: 8px;">This address is outside our delivery boundary</span>
               </div>`;
        
        const canConfirm = data.available !== false;
        const confirmMessage = canConfirm
            ? 'Great! We deliver to your area. Confirm to see available products.'
            : 'This address is outside the delivery boundary. Choose a deliverable location to continue.';
        
        const confirmHTML = `
            <div class="location-confirm-overlay" id="locationConfirmOverlay">
                <div class="location-confirm-popup">
                    
                    <div class="location-confirm-header">
                        <i class="fa-solid fa-location-dot" style="color: #8B5CF6; font-size: 48px;"></i>
                        <h2>📍 Location Detected!</h2>
                    </div>
                    
                    <div class="location-confirm-body">
                        
                        ${serviceStatusHTML}
                        
                        <div class="detected-location-card" style="background: #F3F4F6; padding: 15px; border-radius: 10px; border-left: 4px solid #8B5CF6; margin: 15px 0;">
                            <div class="location-label" style="color: #6B7280; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Your Address</div>
                            <div class="location-main" style="color: #111827; font-size: 16px; font-weight: 600; margin-bottom: 5px;">${data.location}</div>
                            <div class="location-address" style="color: #4B5563; font-size: 14px; line-height: 1.6;">${this.formatAddress(data.address)}</div>
                            ${data.distanceKm ? `<div class="location-distance" style="color: #9CA3AF; font-size: 12px; margin-top: 8px;">~${data.distanceKm} km from center</div>` : ''}
                        </div>
                        
                        <p class="location-confirm-message" style="color: #6B7280; font-size: 13px; text-align: center;">
                            ${confirmMessage}
                        </p>
                        
                    </div>
                    
                    <div class="location-confirm-actions">
                        ${canConfirm ? `<button class="btn-confirm" id="confirmLocationBtn" style="
                            background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
                            color: white;
                            border: none;
                            padding: 14px 30px;
                            border-radius: 10px;
                            font-size: 15px;
                            font-weight: 600;
                            cursor: pointer;
                            width: 100%;
                            margin-bottom: 10px;
                            box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
                        ">
                            <i class="fa-solid fa-check"></i> Confirm & Continue
                        </button>` : ''}
                        <button class="btn-change" id="changeLocationBtnConfirm" style="
                            background: white;
                            color: #6B7280;
                            border: 2px solid #E5E7EB;
                            padding: 12px 30px;
                            border-radius: 10px;
                            font-size: 14px;
                            font-weight: 500;
                            cursor: pointer;
                            width: 100%;
                        ">
                            <i class="fa-solid fa-pen"></i> Change Location
                        </button>
                    </div>
                    
                </div>
            </div>
        `;
        
        document.body.insertAdjacentHTML('beforeend', confirmHTML);
        
        // Confirm button
        const confirmButton = document.getElementById('confirmLocationBtn');
        if (confirmButton) {
            confirmButton.addEventListener('click', () => {
                this.setLocationAuto(data);
            });
        }
        
        // Change button - show manual picker
        document.getElementById('changeLocationBtnConfirm').addEventListener('click', () => {
            document.getElementById('locationConfirmOverlay').remove();
            this.createModal();
            this.fetchLocations();
        });
    }

    /* ========================================
       FORMAT ADDRESS FOR DISPLAY
    ======================================== */
    formatAddress(addressInfo) {
        if (!addressInfo || !addressInfo.address) return 'Location detected';
        
        const addr = addressInfo.address;
        const parts = [];
        
        // Add relevant address components
        if (addr.road || addr.street) parts.push(addr.road || addr.street);
        if (addr.suburb || addr.neighbourhood) parts.push(addr.suburb || addr.neighbourhood);
        if (addr.city || addr.town || addr.village) parts.push(addr.city || addr.town || addr.village);
        if (addr.postcode) parts.push(addr.postcode);
        
        return parts.length > 0 ? parts.join(', ') : addressInfo.displayName;
    }

    /* ========================================
       SET LOCATION AUTO (AFTER CONFIRMATION)
    ======================================== */
    async restoreLocationFromStorage() {
        const savedLocation = localStorage.getItem('mahinzo_user_location');
        const savedAddress = localStorage.getItem('mahinzo_user_address') || '';
        const savedLat = parseFloat(localStorage.getItem('mahinzo_user_lat') || '');
        const savedLng = parseFloat(localStorage.getItem('mahinzo_user_lng') || '');

        if (!savedLocation || !Number.isFinite(savedLat) || !Number.isFinite(savedLng)) {
            return false;
        }

        try {
            const response = await fetch(BASE_CONFIG.ajax('restore_location.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    location: savedLocation,
                    address: savedAddress,
                    lat: savedLat,
                    lng: savedLng
                })
            });

            const result = await response.json();
            if (result.success) {
                this.markLocationSelected(
                    result.location || savedLocation,
                    result.address || savedAddress,
                    Number.isFinite(result.lat) ? result.lat : savedLat,
                    Number.isFinite(result.lng) ? result.lng : savedLng
                );
                return true;
            }
        } catch (error) {
            console.error('Restore location error:', error);
        }

        return false;
    }

    markLocationSelected(location, address = '', lat = null, lng = null) {
        localStorage.setItem('mahinzo_location_selected', 'true');
        localStorage.setItem('mahinzo_user_location', location);
        if (address) {
            localStorage.setItem('mahinzo_user_address', address);
        } else {
            localStorage.removeItem('mahinzo_user_address');
        }

        if (Number.isFinite(lat) && Number.isFinite(lng)) {
            localStorage.setItem('mahinzo_user_lat', String(lat));
            localStorage.setItem('mahinzo_user_lng', String(lng));
        } else {
            localStorage.removeItem('mahinzo_user_lat');
            localStorage.removeItem('mahinzo_user_lng');
        }
        document.body.dataset.locationSet = 'true';
        this.syncHeaderLocation();
    }

    clearStoredLocation() {
        localStorage.removeItem('mahinzo_location_selected');
        localStorage.removeItem('mahinzo_user_location');
        localStorage.removeItem('mahinzo_user_address');
        localStorage.removeItem('mahinzo_user_lat');
        localStorage.removeItem('mahinzo_user_lng');
        delete document.body.dataset.locationSet;

        const badge = document.getElementById('currentLocationBadge');
        if (badge && !document.body.hasAttribute('data-location-set')) {
            badge.remove();
        }
    }

    hidePendingPopupIfSelected() {
        const localLocationSet = localStorage.getItem('mahinzo_location_selected') === 'true'
            && Number.isFinite(parseFloat(localStorage.getItem('mahinzo_user_lat') || ''))
            && Number.isFinite(parseFloat(localStorage.getItem('mahinzo_user_lng') || ''));
        const cookieLocationSet = this.getCookie('mahinzo_location_selected') === 'true'
            && this.getCookie('mahinzo_user_lat') !== ''
            && this.getCookie('mahinzo_user_lng') !== '';
        const sessionLocationSet = document.body.dataset.locationSet === 'true';

        if (!sessionLocationSet && !localLocationSet && !cookieLocationSet) {
            return;
        }

        const confirmOverlay = document.getElementById('locationConfirmOverlay');
        const modalOverlay = document.getElementById('locationModalOverlay');

        if (confirmOverlay) {
            confirmOverlay.remove();
        }
        if (modalOverlay) {
            modalOverlay.remove();
        }
    }

    getCookie(name) {
        const cookieString = document.cookie;
        const cookies = cookieString.split(';').map(cookie => cookie.trim());
        for (const cookie of cookies) {
            const [key, value] = cookie.split('=');
            if (key === name) {
                return decodeURIComponent(value || '');
            }
        }
        return '';
    }

    escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    syncHeaderLocation() {
        const locationName = localStorage.getItem('mahinzo_user_location');
        if (!locationName) {
            return;
        }

        const badge = document.getElementById('currentLocationBadge');
        if (badge) {
            const nameSpan = document.getElementById('currentLocationName');
            if (nameSpan) {
                nameSpan.textContent = locationName;
            }
            return;
        }

        const headerNav = document.querySelector('.header-nav');
        if (!headerNav) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'current-location-badge';
        wrapper.id = 'currentLocationBadge';
        wrapper.style.cursor = 'pointer';
        wrapper.innerHTML = `
            <i class="fa-solid fa-location-dot"></i>
            <span id="currentLocationName">${locationName}</span>
        `;
        wrapper.addEventListener('click', () => {
            if (typeof locationSelector !== 'undefined') {
                locationSelector.openModal();
            }
        });

        headerNav.insertBefore(wrapper, headerNav.firstChild);
    }

    async setLocationAuto(data) {
        
        const confirmOverlay = document.getElementById('locationConfirmOverlay');
        const confirmBtn = document.getElementById('confirmLocationBtn');
        
        // Show loading
        confirmBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Setting Location...';
        confirmBtn.disabled = true;
        
        try {
            const response = await fetch(BASE_CONFIG.ajax('set_location.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    location: data.location,
                    lat: data.lat,
                    lng: data.lng,
                    address: this.formatAddress(data.address),
                    auto: true
                })
            });
            
            const result = await response.json();
            
            if (result.success) {
                this.markLocationSelected(
                    result.location || data.location,
                    result.address || this.formatAddress(data.address),
                    data.lat,
                    data.lng
                );
                
                // Success animation
                confirmOverlay.querySelector('.location-confirm-popup').innerHTML = `
                    <div style="text-align: center; padding: 40px;">
                        <i class="fa-solid fa-circle-check" style="font-size: 64px; color: #10B981; margin-bottom: 20px;"></i>
                        <h2 style="color: #1F2937; margin-bottom: 10px;">Location Set!</h2>
                        <p style="color: #6B7280;">Loading products for ${result.location || data.location}...</p>
                    </div>
                `;
                
                // Reload page after delay
                setTimeout(() => {
                    window.location.href = BASE_CONFIG.url('index.php');
                }, 1500);
                
            } else {
                throw new Error(result.message || 'Failed to set location');
            }
            
	        } catch (error) {
	            console.error('Set location error:', error);
	            confirmBtn.innerHTML = '<i class="fa-solid fa-check"></i> Confirm & Continue';
	            confirmBtn.disabled = false;
	            alert(error && error.message ? error.message : 'Failed to set location. Please try again.');
	        }
	    }

    /* ========================================
       IP-BASED FALLBACK DETECTION
    ======================================== */
    async tryIPBasedDetection() {
        
        try {
            const response = await fetch(BASE_CONFIG.ajax('detect_ip_location.php'));
            const data = await response.json();
            
            if (data.success && data.serviceable) {
                
                // IP location is serviceable - show confirmation
                this.showLocationConfirmation({
                    location: data.matched_location,
                    locationId: null,
                    address: {
                        displayName: `${data.city}, ${data.region}`,
                        address: {
                            city: data.city,
                            state: data.region,
                            country: data.country
                        }
                    },
                    lat: data.lat,
                    lng: data.lng,
                    distanceKm: data.distance_km
                });
                
            } else {
                
                // IP detection failed or not serviceable - show manual picker
                this.createModal();
                this.fetchLocations();
                
                if (data.city) {
                    this.showIPDetectedInfo(data);
                }
            }
            
        } catch (error) {
            console.error('IP detection error:', error);
            // Fallback to manual
            this.createModal();
            this.fetchLocations();
        }
    }

    /* ========================================
       SHOW IP DETECTED INFO (NOT SERVICEABLE)
    ======================================== */
    showIPDetectedInfo(data) {
        const locationList = document.getElementById('locationList');
        if (locationList) {
            locationList.innerHTML = `
                <div style="text-align: center; padding: 30px 20px; border-bottom: 2px solid #E5E7EB; margin-bottom: 20px;">
                    <i class="fa-solid fa-globe" style="font-size: 48px; color: #F7941D; margin-bottom: 15px;"></i>
                    <h3 style="color: #1F2937; font-size: 18px; font-weight: 600; margin-bottom: 10px;">
                        📍 We detected: ${data.city}, ${data.region}
                    </h3>
                    <p style="color: #9CA3AF; font-size: 13px;">
                        We're not available here yet. Please select from available locations:
                    </p>
                </div>
            `;
            setTimeout(() => {
                this.renderLocations(null, true);
            }, 100);
        }
    }

    /* ========================================
       REVERSE GEOCODE (NOMINATIM)
       Get address from coordinates
    ======================================== */
    async reverseGeocode(lat, lon, retryCount = 0) {
        try {
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 10000);
            
            const response = await fetch(
                `https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}&zoom=18&addressdetails=1`,
                {
                    headers: {
                        'Accept-Language': 'en',
                        'User-Agent': 'MahinzoApp/1.0'
                    },
                    signal: controller.signal
                }
            );
            
            clearTimeout(timeoutId);
            
            if (!response.ok) throw new Error(`Geocoding failed: ${response.status}`);
            
            const data = await response.json();
            
            if (!data || !data.address) throw new Error('Invalid geocoding response');
            
            const address = data.address || {};
            const locationName = address.city || 
                                address.town || 
                                address.village || 
                                address.county || 
                                address.state_district ||
                                address.state ||
                                'Unknown Location';
            
            return {
                name: locationName,
                displayName: data.display_name || 'Location detected',
                address: address,
                lat: lat,
                lon: lon
            };
            
        } catch (error) {
            console.error('Reverse geocoding error:', error);
            
            if (retryCount < 1) {
                await new Promise(resolve => setTimeout(resolve, 1000));
                return this.reverseGeocode(lat, lon, retryCount + 1);
            }
            
            return {
                name: `Location (${lat.toFixed(4)}, ${lon.toFixed(4)})`,
                displayName: `Coordinates: ${lat.toFixed(6)}, ${lon.toFixed(6)}`,
                address: {},
                lat: lat,
                lon: lon,
                fallback: true
            };
        }
    }

    /* ========================================
       CREATE MANUAL LOCATION MODAL
    ======================================== */
    createModal() {
        const modalHTML = `
            <div class="location-modal-overlay" id="locationModalOverlay">
                <div class="location-modal">
                    <div class="location-modal-header">
                        <span class="location-icon">📍</span>
                        <h2>Select Your Location</h2>
                        
                    </div>
                    <div class="location-modal-body">
                        
                        <div class="location-search-box">
                            <i class="fa-solid fa-search location-search-icon"></i>
                            <input 
                                type="text" 
                                id="locationSearchInput" 
                                placeholder="Search your exact deliverable address"
                                autocomplete="off"
                            >
                            <i class="fa-solid fa-times location-clear-icon" id="locationClearBtn"></i>
                        </div>

                        <div style="color: #6B7280; font-size: 12px; line-height: 1.5; margin: 10px 0 16px;">
                            Select your preferred delivery location:
                        </div>

                        <div class="location-list-toggle" id="locationToggle">
                            <span>AVAILABLE SERVICE ZONES</span>
                            <i class="fa-solid fa-chevron-down" id="locationToggleIcon"></i>
                        </div>

                        <div class="location-list collapsed" id="locationList">
                            <div style="text-align: center; padding: 20px; color: #9CA3AF;">
                                <i class="fa-solid fa-spinner fa-spin"></i> Loading locations...
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', modalHTML);
        this.modalOverlay = document.getElementById('locationModalOverlay');
        
        this.setupEventListeners();
    }

    setupEventListeners() {
        const searchInput = document.getElementById('locationSearchInput');
        const clearBtn = document.getElementById('locationClearBtn');
        const locationList = document.getElementById('locationList');

        // Search functionality with debounce
        let searchTimeout;
        searchInput.addEventListener('input', (e) => {
            const query = e.target.value.toLowerCase().trim();
            clearBtn.classList.toggle('active', query.length > 0);
            
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                this.filterLocations(query);
            }, 300);
        });

        // Clear search
        clearBtn.addEventListener('click', () => {
            searchInput.value = '';
            clearBtn.classList.remove('active');
            this.filterLocations('');
        });

        if (locationList) {
            locationList.onclick = (e) => {
                const item = e.target.closest('.location-item');
                if (!item) {
                    return;
                }

                const candidateIndex = item.dataset.candidateIndex;
                if (candidateIndex !== undefined && candidateIndex !== '') {
                    const candidate = this.searchResults[Number(candidateIndex)];
                    if (candidate && candidate.available) {
                        this.setLocationFromCandidate(candidate);
                    }
                    return;
                }

                const zoneName = item.dataset.zone;
                if (zoneName) {
                    this.selectLocationDirectly(zoneName);
                }
            };
        }

        // Prevent modal close on click
        this.modalOverlay.addEventListener('click', (e) => {
            if (e.target === this.modalOverlay) {
                this.shakeModal();
            }
        });

        // Toggle location list
        const locationToggle = document.getElementById('locationToggle');

        locationToggle.addEventListener('click', () => {
            locationList.classList.toggle('collapsed');
            locationToggle.classList.toggle('active');
        });
    }

    shakeModal() {
        const modal = document.querySelector('.location-modal');
        modal.style.animation = 'none';
        setTimeout(() => {
            modal.style.animation = 'shake 0.5s';
        }, 10);
    }

    /* ========================================
       MANUAL LOCATION DETECTION (BUTTON CLICK)
    ======================================== */
    async detectCurrentLocationManual() {
        const useLocationBtn = document.getElementById('useMyLocationBtn');
        const originalHTML = useLocationBtn.innerHTML;
        
        if (!navigator.geolocation) {
            this.showError('Geolocation is not supported by your browser');
            return;
        }

        useLocationBtn.disabled = true;
        useLocationBtn.innerHTML = `
            <i class="fa-solid fa-spinner fa-spin"></i>
            <span>Detecting Location...</span>
        `;

        try {
            const position = await this.getPosition({ timeout: 10000 });
            const { latitude, longitude } = position.coords;
            
            useLocationBtn.innerHTML = `
                <i class="fa-solid fa-spinner fa-spin"></i>
                <span>Getting Address...</span>
            `;
            
            const addressInfo = await this.reverseGeocode(latitude, longitude);
            
            useLocationBtn.innerHTML = `
                <i class="fa-solid fa-spinner fa-spin"></i>
                <span>Checking Service Area...</span>
            `;
            
            // Check service area
            const serviceCheck = await fetch(BASE_CONFIG.ajax('check_service_area.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    lat: latitude,
                    lng: longitude,
                    address: addressInfo.displayName
                })
            });
            
            const serviceData = await serviceCheck.json();
            
            useLocationBtn.innerHTML = originalHTML;
            useLocationBtn.disabled = false;
            
            // Show confirmation with detected address
            this.showDetectedLocationConfirmation(addressInfo, serviceData, latitude, longitude);
            
        } catch (error) {
            useLocationBtn.innerHTML = originalHTML;
            useLocationBtn.disabled = false;
            
            let errorMessage = 'Failed to detect location. ';
            if (error.code) {
                switch(error.code) {
                    case 1: errorMessage += 'Please allow location access.'; break;
                    case 2: errorMessage += 'Location unavailable.'; break;
                    case 3: errorMessage += 'Request timed out.'; break;
                }
            }
            
            this.showError(errorMessage);
        }
    }

    showDetectedLocationConfirmation(addressInfo, serviceData, latitude, longitude) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;
        
        // ✅ Auto-expand the location list to show detected location
        locationList.classList.remove('collapsed');
        
        // ✅ Rotate toggle icon to show it's expanded  
        const toggleIcon = document.getElementById('locationToggleIcon');
        if (toggleIcon) {
            toggleIcon.style.transform = 'rotate(180deg)';
        }
        
        // ✅ Smooth scroll to bring detected location into view
        setTimeout(() => {
            locationList.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }, 150);
        
        // Extract city from address
        const address = addressInfo.address || {};
        const detectedCity = address.city || address.town || address.village || address.state_district || 'Your Area';
        
        // ✅ CRITICAL FIX: Match detected city with database location (handles spelling variations)
        const matchedLocation = this.findMatchingLocation(detectedCity);
        const city = matchedLocation || detectedCity;
        const formattedAddress = this.formatAddress(addressInfo);
        
        const canConfirm = Boolean(serviceData.available);

        // Service status display
        const serviceStatus = canConfirm
            ? `<div style="background: #D1FAE5; padding: 12px; border-radius: 8px; margin: 15px 0; border: 1px solid #10B981;">
                   <i class="fa-solid fa-circle-check" style="color: #059669;"></i>
                   <span style="color: #065F46; font-weight: 500; margin-left: 8px;">We deliver to your area</span>
               </div>`
            : `<div style="background: #FEF3C7; padding: 12px; border-radius: 8px; margin: 15px 0; border: 1px solid #F59E0B;">
                   <i class="fa-solid fa-circle-info" style="color: #D97706;"></i>
                   <span style="color: #92400E; font-weight: 500; margin-left: 8px;">Outside the delivery boundary</span>
               </div>`;
        
        // Show if location was matched from database
        const locationMatchInfo = matchedLocation 
            ? `<div style="background: #EDE9FE; padding: 8px 12px; border-radius: 6px; margin: 10px 0; font-size: 12px; color: #6B21A8;">
                   <i class="fa-solid fa-database"></i> Service area: <strong>${city}</strong>
               </div>`
            : '';
        
        locationList.innerHTML = `
            <div style="text-align: center; padding: 30px 20px;">
                <i class="fa-solid fa-location-dot" style="font-size: 48px; color: #8B5CF6; margin-bottom: 15px;"></i>
                <h3 style="color: #1F2937; font-size: 18px; font-weight: 600; margin-bottom: 10px;">
                    📍 Your Location Detected
                </h3>
                
                ${locationMatchInfo}
                ${serviceStatus}
                
                <div style="background: #F3F4F6; padding: 15px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #8B5CF6;">
                    <p style="color: #6B7280; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">Your Address</p>
                    <p style="color: #111827; font-size: 15px; font-weight: 600; line-height: 1.5;">${formattedAddress}</p>
                </div>
                
                ${canConfirm ? `<button id="confirmDetectedLocation" style="
                    background: linear-gradient(135deg, #8B5CF6 0%, #7C3AED 100%);
                    color: white;
                    border: none;
                    padding: 14px 30px;
                    border-radius: 10px;
                    font-size: 15px;
                    font-weight: 600;
                    cursor: pointer;
                    width: 100%;
                    margin-bottom: 10px;
                    box-shadow: 0 4px 12px rgba(139, 92, 246, 0.3);
                    transition: all 0.3s ease;
                ">
                    <i class="fa-solid fa-check-circle"></i> Confirm & Continue
                </button>` : ''}
                
                <button id="changeLocationBtnManual" style="
                    background: white;
                    color: #6B7280;
                    border: 2px solid #E5E7EB;
                    padding: 12px 30px;
                    border-radius: 10px;
                    font-size: 14px;
                    font-weight: 500;
                    cursor: pointer;
                    width: 100%;
                    transition: all 0.3s ease;
                ">
                    <i class="fa-solid fa-repeat"></i> Choose Different Location
                </button>
            </div>
        `;
        
        // Confirm button handler
        setTimeout(() => {
            const confirmBtn = document.getElementById('confirmDetectedLocation');
            if (confirmBtn) {
                confirmBtn.addEventListener('mouseover', function() {
                    this.style.transform = 'translateY(-2px)';
                    this.style.boxShadow = '0 6px 16px rgba(139, 92, 246, 0.4)';
                });
                confirmBtn.addEventListener('mouseout', function() {
                    this.style.transform = 'translateY(0)';
                    this.style.boxShadow = '0 4px 12px rgba(139, 92, 246, 0.3)';
                });
                confirmBtn.addEventListener('click', () => {
                    this.setLocationFromDetection(city, latitude, longitude, formattedAddress);
                });
            }
            
            // Change location button
            const changeBtn = document.getElementById('changeLocationBtnManual');
            if (changeBtn) {
                changeBtn.addEventListener('mouseover', function() {
                    this.style.borderColor = '#8B5CF6';
                    this.style.color = '#8B5CF6';
                });
                changeBtn.addEventListener('mouseout', function() {
                    this.style.borderColor = '#E5E7EB';
                    this.style.color = '#6B7280';
                });
                changeBtn.addEventListener('click', () => {
                    this.renderLocations();
                });
            }
        }, 100);
    }

    async setLocationFromDetection(location, lat, lng, address) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;
        
        locationList.innerHTML = `
            <div style="text-align: center; padding: 40px; color: #9CA3AF;">
                <i class="fa-solid fa-spinner fa-spin" style="font-size: 32px; margin-bottom: 10px;"></i>
                <p>Setting your location...</p>
            </div>
        `;

        try {
            const response = await fetch(BASE_CONFIG.ajax('set_location.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    location: location,
                    lat: lat,
                    lng: lng,
                    address: address,
                    auto: true
                })
            });

            const data = await response.json();

            if (data.success) {
                const resolvedLocation = data.location || location;
                const resolvedAddress = data.address || address;
                this.markLocationSelected(resolvedLocation, resolvedAddress, lat, lng);
                this.showSuccessMessage(resolvedLocation);
                setTimeout(() => {
                    this.closeModal();
                    window.location.href = BASE_CONFIG.url('index.php');
                }, 800);
            } else {
                this.showError(data.message || 'Failed to set location');
            }
        } catch (error) {
            console.error('Error setting location:', error);
            this.showError('Failed to set location. Please try again.');
        }
    }

    async fetchLocations() {
        try {
            const response = await fetch(BASE_CONFIG.ajax('get_locations.php'));
            const data = await response.json();

            if (data.success) {
                this.locations = data.locations;
                this.renderLocations();
            } else {
                this.showError('Failed to load locations');
            }
        } catch (error) {
            console.error('Error fetching locations:', error);
            this.showError('Network error. Please refresh the page.');
        }
    }

    renderLocations(filteredLocations = null, appendMode = false) {
        return this.renderServiceZones(filteredLocations, appendMode);
        const locationList = document.getElementById('locationList');
        if (!locationList) return;
        
        const locationsToRender = filteredLocations || this.locations;
        this.searchResults = [];

        if (locationsToRender.length === 0) {
            if (!appendMode) {
                locationList.innerHTML = `
                    <div class="location-not-found">
                        <i class="fa-solid fa-location-crosshairs"></i>
                        <h3>No service zone found</h3>
                        <p>We're not available in this location yet, but we're coming soon! 🚀</p>
                    </div>
                `;
            }
            return;
        }

        const locationsHTML = locationsToRender.map(location => `
            <div class="location-item" data-location="${location.location_name}">
                <span class="location-item-name">${location.location_name}</span>
                <i class="fa-solid fa-arrow-right location-item-icon"></i>
            </div>
        `).join('');

        if (appendMode) {
            locationList.insertAdjacentHTML('beforeend', locationsHTML);
        } else {
            locationList.innerHTML = locationsHTML;
        }

        // Event delegation for location items
        locationList.addEventListener('click', (e) => {
            const item = e.target.closest('.location-item');
            if (item) {
                const locationName = item.dataset.location;
                if (locationName) {
                    this.selectLocation(locationName);
                }
            }
        });
    }

    filterLocations(query) {
        const normalizedQuery = (query || '').trim().toLowerCase();

        if (!query) {
            this.activeSearchToken += 1;
            this.renderServiceZones();
            return;
        }

        const exactZoneMatch = this.getExactZoneMatch(normalizedQuery);
        if (exactZoneMatch) {
            this.activeSearchToken += 1;
            this.renderZoneSearchPrompt(exactZoneMatch.location_name);
            return;
        }

        if (normalizedQuery.length >= 3) {
            this.searchDeliverableAddresses(query.trim());
            return;
        }

        const filteredZones = this.locations.filter(location =>
            location.location_name.toLowerCase().includes(normalizedQuery)
        );

        this.renderServiceZones(filteredZones);
        return;

        if (!query) {
            this.renderLocations();
            return;
        }

        const filtered = this.locations.filter(location => 
            location.location_name.toLowerCase().includes(query)
        );

        this.renderLocations(filtered);
    }

    renderServiceZones(filteredLocations = null, appendMode = false) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;

        const locationsToRender = filteredLocations || this.locations;
        this.searchResults = [];

        if (locationsToRender.length === 0) {
            const emptyState = `
                <div class="location-not-found">
                    <i class="fa-solid fa-location-crosshairs"></i>
                    <h3>No service zone found</h3>
                    <p>We're not available in this location yet, but we're coming soon! 🚀</p>
                </div>
            `;

            if (appendMode) {
                locationList.insertAdjacentHTML('beforeend', emptyState);
            } else {
                locationList.innerHTML = emptyState;
            }
            return;
        }

        const locationsHTML = locationsToRender.map((location) => {
            const zoneName = this.escapeHtml(location.location_name);
            return `
                <div class="location-item" data-zone="${zoneName}" style="cursor: pointer; transition: all 0.3s ease;">
                    <div>
                        <span class="location-item-name">${zoneName}</span>
                        <div style="font-size: 12px; color: #6B7280; margin-top: 4px;">
                            Click to select this location
                        </div>
                    </div>
                    <i class="fa-solid fa-arrow-right location-item-icon"></i>
                </div>
            `;
        }).join('');

        if (appendMode) {
            locationList.insertAdjacentHTML('beforeend', locationsHTML);
        } else {
            locationList.innerHTML = locationsHTML;
        }
    }

    getExactZoneMatch(query) {
        if (!query) {
            return null;
        }

        return this.locations.find((location) =>
            location.location_name.toLowerCase() === query
        ) || null;
    }

    renderZoneSearchPrompt(zoneName) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;

        const safeZoneName = this.escapeHtml(zoneName);
        locationList.innerHTML = `
            <div class="location-not-found">
                <i class="fa-solid fa-map-location-dot" style="color: #8B5CF6;"></i>
                <h3>${safeZoneName} service zone selected</h3>
                <p>Type your street, area, landmark, or full address inside ${safeZoneName} to verify delivery.</p>
            </div>
        `;
    }

    async searchDeliverableAddresses(query) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;

        const requestToken = ++this.activeSearchToken;
        this.searchResults = [];
        locationList.innerHTML = `
            <div style="text-align: center; padding: 32px 20px; color: #6B7280;">
                <i class="fa-solid fa-spinner fa-spin" style="font-size: 28px; margin-bottom: 10px;"></i>
                <p>Checking if this address is inside our delivery boundary...</p>
            </div>
        `;

        try {
            const response = await fetch(BASE_CONFIG.ajax('address_lookup.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    query: query,
                    limit: 6
                })
            });

            const data = await response.json();
            if (requestToken !== this.activeSearchToken) {
                return;
            }

            if (!data.success) {
                this.showNotAvailableMessage(data.message || 'Unable to verify this address right now.');
                return;
            }

            this.searchResults = Array.isArray(data.candidates) ? data.candidates : [];
            this.renderAddressResults(this.searchResults, data.message || '');
        } catch (error) {
            console.error('Address lookup error:', error);
            if (requestToken !== this.activeSearchToken) {
                return;
            }
            this.showError('Unable to verify this address right now. Please try again.');
        }
    }

    renderAddressResults(candidates, message = '') {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;

        if (!candidates || candidates.length === 0) {
            this.showNotAvailableMessage(message || 'No searched address is inside our configured delivery boundary.');
            return;
        }

        const safeMessage = message ? `<p style="color: #6B7280; font-size: 12px; margin-bottom: 14px;">${this.escapeHtml(message)}</p>` : '';
        const resultsHTML = candidates.map((candidate, index) => {
            const deliverable = Boolean(candidate.available);
            const addressText = this.escapeHtml(this.buildCandidateAddress(candidate));
            const zoneName = this.escapeHtml(candidate.service_location || candidate.location_name || candidate.city || 'Detected area');
            const statusBadge = deliverable
                ? `<span style="display: inline-flex; align-items: center; gap: 6px; background: #D1FAE5; color: #065F46; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 600;">Deliverable</span>`
                : `<span style="display: inline-flex; align-items: center; gap: 6px; background: #FEF3C7; color: #92400E; padding: 4px 10px; border-radius: 999px; font-size: 11px; font-weight: 600;">Outside Boundary</span>`;
            const helperText = deliverable
                ? `Inside service zone: ${zoneName}`
                : this.escapeHtml(candidate.message || 'We do not deliver to this address yet.');
            const itemStyle = deliverable
                ? ''
                : 'style="opacity: 0.82; cursor: not-allowed; border-style: dashed;"';

            return `
                <div class="location-item" data-candidate-index="${index}" ${itemStyle}>
                    <div style="display: flex; flex-direction: column; gap: 8px; flex: 1;">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            ${statusBadge}
                            <span style="font-size: 12px; color: #6B7280;">${deliverable ? 'Verified exact address' : 'Unavailable address'}</span>
                        </div>
                        <div class="location-item-name" style="line-height: 1.5;">${addressText}</div>
                        <div style="font-size: 12px; color: #6B7280; line-height: 1.5;">${helperText}</div>
                    </div>
                    <i class="fa-solid ${deliverable ? 'fa-arrow-right' : 'fa-ban'} location-item-icon"></i>
                </div>
            `;
        }).join('');

        locationList.innerHTML = `
            ${safeMessage}
            ${resultsHTML}
        `;
    }

    buildCandidateAddress(candidate) {
        if (!candidate || typeof candidate !== 'object') {
            return '';
        }

        const displayName = String(candidate.display_name || '').trim();
        if (displayName) {
            return displayName;
        }

        const parts = [
            candidate.street_address,
            candidate.area,
            candidate.city,
            candidate.state,
            candidate.pincode
        ]
            .map((part) => String(part || '').trim())
            .filter(Boolean);

        return parts.join(', ');
    }

    searchWithinZone(zoneName) {
        const searchInput = document.getElementById('locationSearchInput');
        const clearBtn = document.getElementById('locationClearBtn');
        if (searchInput) {
            searchInput.value = `${zoneName}, `;
            searchInput.focus();
            const cursorPosition = searchInput.value.length;
            if (typeof searchInput.setSelectionRange === 'function') {
                searchInput.setSelectionRange(cursorPosition, cursorPosition);
            }
        }

        if (clearBtn) {
            clearBtn.classList.add('active');
        }

        this.activeSearchToken += 1;
        this.renderZoneSearchPrompt(zoneName);
    }

    async setLocationFromCandidate(candidate) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;

        if (!candidate || !candidate.available) {
            this.showNotAvailableMessage(candidate && candidate.message
                ? candidate.message
                : 'This address is outside our configured delivery boundary.');
            return;
        }

        const latitude = parseFloat(candidate.latitude);
        const longitude = parseFloat(candidate.longitude);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
            this.showError('Exact address coordinates are missing. Please search again.');
            return;
        }

        const resolvedAddress = this.buildCandidateAddress(candidate);
        locationList.innerHTML = `
            <div style="text-align: center; padding: 40px; color: #9CA3AF;">
                <i class="fa-solid fa-spinner fa-spin" style="font-size: 32px; margin-bottom: 10px;"></i>
                <p>Setting your location...</p>
            </div>
        `;

        try {
            const response = await fetch(BASE_CONFIG.ajax('set_location.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    location: candidate.service_location || candidate.location_name || candidate.city || '',
                    lat: latitude,
                    lng: longitude,
                    address: resolvedAddress,
                    auto: true
                })
            });

            const data = await response.json();
            if (data.success && data.available) {
                const resolvedLocation = data.location || candidate.service_location || candidate.location_name || candidate.city || 'Your Area';
                this.markLocationSelected(resolvedLocation, data.address || resolvedAddress, latitude, longitude);
                this.showSuccessMessage(resolvedLocation);
                setTimeout(() => {
                    this.closeModal();
                    window.location.href = BASE_CONFIG.url('index.php');
                }, 800);
                return;
            }

            this.showNotAvailableMessage(data.message || 'This address is outside our configured delivery boundary.');
        } catch (error) {
            console.error('Error setting location from candidate:', error);
            this.showError('Failed to set this address. Please try again.');
        }
    }

    /**
     * Find matching location from database locations
     * Handles spelling variations like "Aruppukkottai" vs "Aruppukottai"
     */
    findMatchingLocation(detectedCity) {
        if (!detectedCity || !this.locations || this.locations.length === 0) {
            console.log('🔍 No locations to match against');
            return null;
        }
        
        const normalizedDetected = detectedCity.toLowerCase().trim();
        console.log(`🔍 Searching for: "${detectedCity}" (normalized: "${normalizedDetected}")`);
        console.log(`📋 Available locations:`, this.locations.map(l => l.location_name));
        
        // 1. Try exact match (case-insensitive)
        let match = this.locations.find(loc => 
            loc.location_name.toLowerCase() === normalizedDetected
        );
        if (match) {
            console.log(`✅ Exact match found: "${match.location_name}"`);
            return match.location_name;
        }
        
        // 2. Try fuzzy match (handles single/double char variations like p/pp)
        // Normalize by removing repeated characters for comparison
        const simplifyString = (str) => {
            return str.toLowerCase()
                .replace(/[\s-_]/g, '') // Remove spaces, hyphens, underscores
                .replace(/(.)\1+/g, '$1'); // Replace repeated chars with single (pp -> p)
        };
        
        const simplifiedDetected = simplifyString(normalizedDetected);
        console.log(`🔄 Trying fuzzy match with simplified: "${simplifiedDetected}"`);
        match = this.locations.find(loc => {
            const simplifiedDb = simplifyString(loc.location_name);
            return simplifiedDb === simplifiedDetected;
        });
        if (match) {
            console.log(`✅ Fuzzy match found: "${match.location_name}"`);
            return match.location_name;
        }
        
        // 3. Try partial match (detected city contains or is contained in DB location)
        console.log(`🔄 Trying partial match...`);
        match = this.locations.find(loc => {
            const dbName = loc.location_name.toLowerCase();
            return dbName.includes(normalizedDetected) || normalizedDetected.includes(dbName);
        });
        if (match) {
            console.log(`✅ Partial match found: "${match.location_name}"`);
            return match.location_name;
        }
        
        // 4. No match found - return null to use detected city as-is
        console.log(`❌ No match found for "${detectedCity}"`);
        return null;
    }

    async selectLocation(locationName) {
        this.searchWithinZone(locationName);
    }

    async selectLocationDirectly(locationName) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;

        locationList.innerHTML = `
            <div style="text-align: center; padding: 40px; color: #9CA3AF;">
                <i class="fa-solid fa-spinner fa-spin" style="font-size: 32px; margin-bottom: 10px;"></i>
                <p>Setting your location...</p>
            </div>
        `;

        try {
            const response = await fetch(BASE_CONFIG.ajax('set_location.php'), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    location: locationName,
                    lat: null,
                    lng: null,
                    address: locationName,
                    auto: false
                })
            });

            const data = await response.json();
            if (data.success) {
                const resolvedLocation = data.location || locationName;
                const resolvedAddress = data.address || resolvedLocation;
                const parsedLat = data.lat !== null && data.lat !== '' ? Number(data.lat) : null;
                const parsedLng = data.lng !== null && data.lng !== '' ? Number(data.lng) : null;
                const resolvedLat = Number.isFinite(parsedLat) ? parsedLat : null;
                const resolvedLng = Number.isFinite(parsedLng) ? parsedLng : null;

                this.markLocationSelected(resolvedLocation, resolvedAddress, resolvedLat, resolvedLng);
                this.showSuccessMessage(resolvedLocation);
                setTimeout(() => {
                    this.closeModal();
                    window.location.href = BASE_CONFIG.url('index.php');
                }, 800);
                return;
            }

            this.showError(data.message || 'Failed to set location. Please try again.');
        } catch (error) {
            console.error('Error setting location directly:', error);
            this.showError('Failed to set location. Please try again.');
        }
    }

    showSuccessMessage(locationName) {
        const message = document.createElement('div');
        message.className = 'location-success-message';
        message.innerHTML = `
            <i class="fa-solid fa-check-circle"></i>
            <span>Location set to <strong>${locationName}</strong></span>
        `;
        document.body.appendChild(message);

        setTimeout(() => {
            message.remove();
        }, 3000);
    }

    showNotAvailableMessage(message) {
        const locationList = document.getElementById('locationList');
        if (!locationList) return;
        
        locationList.innerHTML = `
            <div class="location-not-found">
                <i class="fa-solid fa-map-location-dot" style="color: #F7941D;"></i>
                <h3>Outside Delivery Boundary</h3>
                <p>${this.escapeHtml(message)}</p>
                <button class="location-detect-btn" onclick="locationSelector.fetchLocations()">
                    <i class="fa-solid fa-arrow-left"></i> Search Another Address
                </button>
            </div>
        `;
    }

    showError(message) {
        const locationList = document.getElementById('locationList');
        if (locationList) {
            locationList.innerHTML = `
                <div class="location-not-found">
                    <i class="fa-solid fa-circle-exclamation" style="color: #EF4444;"></i>
                    <h3>Oops!</h3>
                    <p>${message}</p>
                    <button class="location-detect-btn" onclick="location.reload()">
                        <i class="fa-solid fa-rotate-right"></i> Retry
                    </button>
                </div>
            `;
        }
    }

    closeModal() {
        if (this.modalOverlay) {
            this.modalOverlay.classList.add('hidden');
            setTimeout(() => {
                this.modalOverlay.remove();
            }, 300);
        }
    }

    openModal() {
        this.createModal();
        this.fetchLocations();
    }
}

// CSS for location system
if (!document.getElementById('location-system-styles')) {
    const styleSheet = document.createElement('style');
    styleSheet.id = 'location-system-styles';
    styleSheet.textContent = `
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            10%, 30%, 50%, 70%, 90% { transform: translateX(-10px); }
            20%, 40%, 60%, 80% { transform: translateX(10px); }
        }
        
        /* Confirmation Popup Styles */
        .location-confirm-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10000;
            animation: fadeIn 0.3s;
        }
        
        .location-confirm-popup {
            background: white;
            border-radius: 16px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-width: 480px;
            width: 90%;
            animation: slideUp 0.4s;
        }
        
        .location-confirm-header {
            text-align: center;
            padding: 30px 30px 20px;
            border-bottom: 2px solid #F3F4F6;
        }
        
        .location-confirm-header h2 {
            color: #1F2937;
            font-size: 24px;
            font-weight: 700;
            margin: 15px 0 0;
        }
        
        .location-confirm-body {
            padding: 30px;
        }
        
        .detected-location-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        
        .location-label {
            font-size: 12px;
            opacity: 0.9;
            margin-bottom: 8px;
        }
        
        .location-main {
            font-size: 22px;
            font-weight: 700;
            margin-bottom: 8px;
        }
        
        .location-address {
            font-size: 14px;
            opacity: 0.9;
            line-height: 1.5;
        }
        
        .location-distance {
            font-size: 12px;
            opacity: 0.8;
            margin-top: 8px;
        }
        
        .location-confirm-message {
            text-align: center;
            color: #6B7280;
            font-size: 14px;
            line-height: 1.6;
        }
        
        .location-confirm-actions {
            padding: 0 30px 30px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        
        .btn-confirm, .btn-change {
            padding: 14px 20px;
            border: none;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.3s;
        }
        
        .btn-confirm {
            background: linear-gradient(135deg, #10B981, #059669);
            color: white;
        }
        
        .btn-confirm:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
        }
        
        .btn-change {
            background: #F3F4F6;
            color: #6B7280;
        }
        
        .btn-change:hover {
            background: #E5E7EB;
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    `;
    document.head.appendChild(styleSheet);
}

// Initialize on DOM ready
let locationSelector;
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        locationSelector = new LocationSelector();
    });
} else {
    locationSelector = new LocationSelector();
}
