(function () {
    if (window.MahinzoAddressBoundary) {
        return;
    }

    const ensureStyles = () => {
        if (document.getElementById('mhnz-address-boundary-styles')) {
            return;
        }

        const style = document.createElement('style');
        style.id = 'mhnz-address-boundary-styles';
        style.textContent = `
            .mhnz-address-status {
                display: block;
                margin-top: 10px;
                padding: 10px 12px;
                border-radius: 10px;
                font-size: 13px;
                line-height: 1.5;
                background: #f3f4f6;
                color: #4b5563;
            }
            .mhnz-address-status.is-success {
                background: #ecfdf5;
                color: #065f46;
                border: 1px solid #a7f3d0;
            }
            .mhnz-address-status.is-error {
                background: #fef2f2;
                color: #b91c1c;
                border: 1px solid #fecaca;
            }
            .mhnz-address-status.is-loading {
                background: #eff6ff;
                color: #1d4ed8;
                border: 1px solid #bfdbfe;
            }
            .mhnz-address-status.is-info {
                background: #fff7ed;
                color: #9a3412;
                border: 1px solid #fed7aa;
            }
            .mhnz-address-suggestions {
                margin-top: 12px;
                display: none;
                gap: 10px;
                flex-direction: column;
            }
            .mhnz-address-suggestions.is-visible {
                display: flex;
            }
            .mhnz-address-suggestion {
                width: 100%;
                text-align: left;
                border: 1px solid #e5e7eb;
                border-radius: 12px;
                background: #ffffff;
                padding: 12px 14px;
                cursor: pointer;
                transition: border-color 0.2s ease, box-shadow 0.2s ease, transform 0.2s ease;
            }
            .mhnz-address-suggestion:hover {
                border-color: #f59e0b;
                box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
                transform: translateY(-1px);
            }
            .mhnz-address-suggestion.is-unavailable {
                border-color: #fcd34d;
                background: #fffbeb;
            }
            .mhnz-address-suggestion__head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                margin-bottom: 6px;
            }
            .mhnz-address-suggestion__title {
                font-size: 14px;
                font-weight: 600;
                color: #111827;
            }
            .mhnz-address-suggestion__meta {
                font-size: 12px;
                line-height: 1.5;
                color: #6b7280;
            }
            .mhnz-address-suggestion__badge {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                padding: 4px 9px;
                border-radius: 999px;
                font-size: 11px;
                font-weight: 700;
                white-space: nowrap;
            }
            .mhnz-address-suggestion__badge.is-success {
                background: #dcfce7;
                color: #166534;
            }
            .mhnz-address-suggestion__badge.is-warning {
                background: #fef3c7;
                color: #92400e;
            }
            .mhnz-address-suggestions__empty {
                padding: 12px 14px;
                border: 1px dashed #d1d5db;
                border-radius: 12px;
                color: #6b7280;
                font-size: 13px;
                background: #f9fafb;
            }
        `;
        document.head.appendChild(style);
    };

    const postJson = async (url, payload) => {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload || {})
        });

        let data = null;
        try {
            data = await response.json();
        } catch (error) {
            data = null;
        }

        if (!response.ok || !data) {
            const message = data && data.message ? data.message : 'Unable to verify address right now.';
            throw new Error(message);
        }

        return data;
    };

    const normalizeText = (value) => String(value || '').replace(/\s+/g, ' ').trim();
    const digitsOnly = (value) => String(value || '').replace(/\D+/g, '');

    class AddressBoundaryManager {
        constructor(config) {
            ensureStyles();

            this.config = config || {};
            this.searchTimer = null;
            this.isFilling = false;
            this.verifiedCandidate = null;
            this.coordinateLookupToken = 0;

            this.form = this.config.form || null;
            this.searchInput = this.config.searchInput || null;
            this.locationNameInput = this.config.locationNameInput || null;
            this.flatFloorInput = this.config.flatFloorInput || null;
            this.buildingNameInput = this.config.buildingNameInput || null;
            this.streetInput = this.config.streetInput || null;
            this.landmarkInput = this.config.landmarkInput || null;
            this.areaInput = this.config.areaInput || null;
            this.cityInput = this.config.cityInput || null;
            this.stateInput = this.config.stateInput || null;
            this.pincodeInput = this.config.pincodeInput || null;
            this.latitudeInput = this.config.latitudeInput || null;
            this.longitudeInput = this.config.longitudeInput || null;
            this.statusElement = this.config.statusElement || null;
            this.suggestionsElement = this.config.suggestionsElement || null;
            this.currentLocationButton = this.config.currentLocationButton || null;
            this.currentLocationButtonLabel = this.config.currentLocationButtonLabel || null;

            this.bind();
            this.syncExistingCoordinates();
        }

        bind() {
            if (this.searchInput) {
                this.searchInput.addEventListener('input', () => {
                    if (this.isFilling) {
                        return;
                    }

                    this.clearVerifiedCoordinates(true);
                    const query = normalizeText(this.searchInput.value);
                    if (query.length < (this.config.minQueryLength || 3)) {
                        this.renderSuggestions([]);
                        if (query === '') {
                            this.setStatus(this.config.defaultStatusText || 'Search and select a deliverable address.', 'info');
                        }
                        this.notifyStateChange();
                        return;
                    }

                    this.setStatus('Searching deliverable addresses...', 'loading');
                    clearTimeout(this.searchTimer);
                    this.searchTimer = setTimeout(() => {
                        this.lookupByQuery(query);
                    }, this.config.searchDebounceMs || 350);
                });
            }

            (this.config.invalidateFields || []).forEach((field) => {
                if (!field) {
                    return;
                }

                field.addEventListener('input', () => {
                    if (this.isFilling) {
                        return;
                    }

                    if (!this.hasVerifiedCoordinates()) {
                        this.notifyStateChange();
                        return;
                    }

                    this.clearVerifiedCoordinates(true);
                    this.setStatus('Address changed. Search and select the updated address to continue.', 'info');
                    this.notifyStateChange();
                });
            });

            if (this.currentLocationButton) {
                this.currentLocationButton.addEventListener('click', () => {
                    this.lookupCurrentLocation();
                });
            }

            [this.flatFloorInput, this.buildingNameInput].forEach((field) => {
                if (!field) {
                    return;
                }

                field.addEventListener('input', () => {
                    if (this.isFilling) {
                        return;
                    }

                    delete field.dataset.autofilled;
                });
            });

            if (this.form) {
                this.form.addEventListener('submit', (event) => {
                    if (!this.hasVerifiedCoordinates()) {
                        event.preventDefault();
                        this.setStatus('Use current location, Verify Typed Address, or search and select a deliverable address before continuing.', 'error');
                        if (this.searchInput) {
                            this.searchInput.focus();
                        }
                    }
                });
            }
        }

        applyAutoFieldValue(field, nextValue, options = {}) {
            if (!field) {
                return;
            }

            const normalizedValue = normalizeText(nextValue);
            const currentValue = normalizeText(field.value);
            const isAutoFilled = field.dataset.autofilled === '1';

            if (normalizedValue !== '') {
                if (currentValue === '' || isAutoFilled) {
                    field.value = normalizedValue;
                    field.dataset.autofilled = '1';
                }

                return;
            }

            if (options.clearOnBlank && isAutoFilled) {
                field.value = '';
                delete field.dataset.autofilled;
            }
        }

        syncExistingCoordinates() {
            if (!this.hasCoordinateInputs()) {
                return;
            }

            const lat = parseFloat(this.latitudeInput.value || '');
            const lng = parseFloat(this.longitudeInput.value || '');
            if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
                if (this.statusElement && normalizeText(this.statusElement.textContent) === '') {
                    this.setStatus(this.config.defaultStatusText || 'Search and select a deliverable address.', 'info');
                }
                this.notifyStateChange();
                return;
            }

            this.verifiedCandidate = {
                latitude: lat,
                longitude: lng,
                display_name: normalizeText(this.searchInput ? this.searchInput.value : ''),
                location_name: normalizeText(this.locationNameInput ? this.locationNameInput.value : ''),
                street_address: normalizeText(this.streetInput ? this.streetInput.value : ''),
                area: normalizeText(this.areaInput ? this.areaInput.value : ''),
                city: normalizeText(this.cityInput ? this.cityInput.value : ''),
                state: normalizeText(this.stateInput ? this.stateInput.value : ''),
                pincode: digitsOnly(this.pincodeInput ? this.pincodeInput.value : ''),
                landmark: normalizeText(this.landmarkInput ? this.landmarkInput.value : '')
            };

            if (this.statusElement) {
                this.setStatus('Saved address coordinates are available. Update location details only if the place changes.', 'success');
            }

            this.notifyStateChange();
        }

        hasCoordinateInputs() {
            return Boolean(this.latitudeInput && this.longitudeInput);
        }

        hasVerifiedCoordinates() {
            if (!this.hasCoordinateInputs()) {
                return false;
            }

            const lat = parseFloat(this.latitudeInput.value || '');
            const lng = parseFloat(this.longitudeInput.value || '');

            return Number.isFinite(lat) && Number.isFinite(lng);
        }

        clearVerifiedCoordinates(silent) {
            this.coordinateLookupToken += 1;
            this.verifiedCandidate = null;
            if (this.latitudeInput) {
                this.latitudeInput.value = '';
            }
            if (this.longitudeInput) {
                this.longitudeInput.value = '';
            }

            if (!silent) {
                this.setStatus(this.config.defaultStatusText || 'Search and select a deliverable address.', 'info');
            }

            if (typeof this.config.onVerificationCleared === 'function') {
                this.config.onVerificationCleared(this);
            }
        }

        setStatus(message, type) {
            if (!this.statusElement) {
                return;
            }

            const nextType = type || 'info';
            this.statusElement.textContent = message;
            this.statusElement.classList.add('mhnz-address-status');
            this.statusElement.classList.remove('is-success', 'is-error', 'is-loading', 'is-info');
            this.statusElement.classList.add(`is-${nextType}`);
        }

        setCurrentLocationButtonLoading(loading, label) {
            if (!this.currentLocationButton) {
                return;
            }

            if (loading) {
                this.currentLocationButton.disabled = true;
                this.currentLocationButton.dataset.originalHtml = this.currentLocationButton.innerHTML;
                this.currentLocationButton.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i><span>' + (label || 'Checking...') + '</span>';
                return;
            }

            this.currentLocationButton.disabled = false;
            if (this.currentLocationButton.dataset.originalHtml) {
                this.currentLocationButton.innerHTML = this.currentLocationButton.dataset.originalHtml;
                delete this.currentLocationButton.dataset.originalHtml;
            }

            if (this.currentLocationButtonLabel) {
                this.currentLocationButtonLabel.textContent = this.config.currentLocationButtonText || 'Use My Current Location';
            }
        }

        async lookupByQuery(query, options = {}) {
            try {
                const payload = await postJson(BASE_CONFIG.ajax('address_lookup.php'), {
                    query,
                    limit: options.limit || this.config.searchLimit || 5
                });

                const candidates = Array.isArray(payload.candidates) ? payload.candidates : [];
                const source = normalizeText(options.source || 'search') || 'search';
                const serviceableCandidates = candidates.filter((candidate) => Boolean(candidate && candidate.available));
                this.renderSuggestions(candidates);

                if (candidates.length === 0) {
                    this.setStatus(payload.message || 'No address results found for this query.', 'error');
                    return null;
                }

                if (options.autoApplySingleServiceable && serviceableCandidates.length === 1) {
                    this.applyCandidate(serviceableCandidates[0], source);
                    return serviceableCandidates[0];
                }

                if ((payload.serviceable_count || 0) > 0) {
                    this.setStatus(
                        options.multipleMessage || 'Select one verified address result to continue.',
                        'info'
                    );
                } else {
                    this.setStatus(payload.message || 'No result is inside our delivery boundary.', 'error');
                }

                return null;
            } catch (error) {
                this.renderSuggestions([]);
                this.setStatus(error.message || 'Unable to search this address right now.', 'error');
                return null;
            }
        }

        async lookupCurrentLocation() {
            if (!navigator.geolocation) {
                this.setStatus('Current location is not supported in this browser.', 'error');
                return;
            }

            this.setCurrentLocationButtonLoading(true, 'Checking current location...');
            this.setStatus('Detecting your current location...', 'loading');

            navigator.geolocation.getCurrentPosition(
                async (position) => {
                    try {
                        await this.verifyCoordinates(position.coords.latitude, position.coords.longitude, {
                            source: 'coords'
                        });
                    } catch (error) {
                        this.setStatus(error.message || 'Unable to verify your current location right now.', 'error');
                    } finally {
                        this.setCurrentLocationButtonLoading(false);
                    }
                },
                (error) => {
                    let message = 'Current location could not be accessed.';
                    if (error && error.code === 1) {
                        message = 'Location permission was denied. Please allow location access and try again.';
                    } else if (error && error.code === 2) {
                        message = 'Your location could not be detected. Turn on GPS or device location and try again.';
                    } else if (error && error.code === 3) {
                        message = 'Current location request timed out. Please try again.';
                    }

                    this.setStatus(message, 'error');
                    this.setCurrentLocationButtonLoading(false);
                },
                {
                    enableHighAccuracy: true,
                    timeout: 12000,
                    maximumAge: 0
                }
            );
        }

        async verifyCoordinates(latitude, longitude, options = {}) {
            const source = normalizeText(options.source || 'coords') || 'coords';
            const lat = typeof latitude === 'number' ? latitude : parseFloat(latitude || '');
            const lng = typeof longitude === 'number' ? longitude : parseFloat(longitude || '');

            if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
                this.clearVerifiedCoordinates(true);
                this.setStatus('Unable to verify these map coordinates right now.', 'error');
                this.notifyStateChange();
                return null;
            }

            const requestToken = ++this.coordinateLookupToken;

            if (source === 'map') {
                this.setStatus('Checking pinned location...', 'loading');
            }

            try {
                const payload = await postJson(BASE_CONFIG.ajax('address_lookup.php'), {
                    lat,
                    lng
                });

                if (requestToken !== this.coordinateLookupToken) {
                    return null;
                }

                const candidate = payload.candidate || null;
                if (!candidate || !candidate.available) {
                    const message = candidate && candidate.message
                        ? candidate.message
                        : (payload.message || 'This location is outside the delivery boundary.');
                    this.renderSuggestions([]);
                    this.clearVerifiedCoordinates(true);
                    this.setStatus(message, 'error');

                    if (source === 'coords' && typeof this.config.onUnavailableCurrentLocation === 'function') {
                        this.config.onUnavailableCurrentLocation(candidate, this);
                    }

                    if (typeof this.config.onUnavailableCoordinates === 'function') {
                        this.config.onUnavailableCoordinates(candidate, source, this);
                    }

                    this.notifyStateChange();
                    return null;
                }

                this.applyCandidate(candidate, source);
                return candidate;
            } catch (error) {
                if (requestToken !== this.coordinateLookupToken) {
                    return null;
                }

                this.setStatus(error.message || 'Unable to verify coordinates right now.', 'error');
                this.notifyStateChange();
                return null;
            }
        }

        applyCandidate(candidate, source) {
            this.isFilling = true;

            if (this.searchInput) {
                this.searchInput.value = normalizeText(candidate.display_name || candidate.location_name || '');
            }

            if (this.locationNameInput) {
                this.locationNameInput.value = normalizeText(candidate.location_name || candidate.area || candidate.city || '');
            }

            this.applyAutoFieldValue(this.flatFloorInput, candidate.flat_floor || '', {
                clearOnBlank: source === 'coords' || source === 'map'
            });
            this.applyAutoFieldValue(this.buildingNameInput, candidate.building_name || '', {
                clearOnBlank: source === 'coords' || source === 'map'
            });

            if (this.streetInput && normalizeText(candidate.street_address) !== '') {
                this.streetInput.value = normalizeText(candidate.street_address);
            }

            if (this.areaInput) {
                this.areaInput.value = normalizeText(candidate.area || '');
            }

            if (this.cityInput) {
                this.cityInput.value = normalizeText(candidate.city || '');
            }

            if (this.stateInput) {
                this.stateInput.value = normalizeText(candidate.state || this.stateInput.value || this.config.defaultState || 'Tamil Nadu');
            }

            if (this.pincodeInput) {
                this.pincodeInput.value = digitsOnly(candidate.pincode || '').slice(0, 6);
            }

            if (this.landmarkInput && normalizeText(this.landmarkInput.value) === '' && normalizeText(candidate.landmark) !== '') {
                this.landmarkInput.value = normalizeText(candidate.landmark);
            }

            if (this.latitudeInput) {
                this.latitudeInput.value = String(candidate.latitude || '');
            }

            if (this.longitudeInput) {
                this.longitudeInput.value = String(candidate.longitude || '');
            }

            this.isFilling = false;
            this.verifiedCandidate = candidate;
            this.renderSuggestions([]);

            if (typeof this.config.onCandidateSelected === 'function') {
                this.config.onCandidateSelected(candidate, source, this);
            }

            const serviceZone = normalizeText(candidate.service_location || '');
            const statusMessage = source === 'coords'
                ? (serviceZone !== '' ? `Current location verified inside ${serviceZone}.` : 'Current location verified inside the delivery boundary.')
                : (
                    source === 'map'
                        ? (serviceZone !== '' ? `Pinned location verified inside ${serviceZone}.` : 'Pinned location verified inside the delivery boundary.')
                        : (
                            source === 'manual'
                                ? (serviceZone !== '' ? `Typed address verified inside ${serviceZone}.` : 'Typed address verified inside the delivery boundary.')
                                : (serviceZone !== '' ? `Address verified inside ${serviceZone}.` : 'Address verified inside the delivery boundary.')
                        )
                );
            this.setStatus(statusMessage, 'success');
            this.notifyStateChange();
        }

        renderSuggestions(candidates) {
            if (!this.suggestionsElement) {
                return;
            }

            const nextCandidates = Array.isArray(candidates) ? candidates : [];
            this.suggestionsElement.innerHTML = '';
            this.suggestionsElement.classList.add('mhnz-address-suggestions');
            this.suggestionsElement.classList.toggle('is-visible', nextCandidates.length > 0);

            if (nextCandidates.length === 0) {
                return;
            }

            nextCandidates.forEach((candidate) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'mhnz-address-suggestion' + (candidate.available ? '' : ' is-unavailable');

                const badgeClass = candidate.available ? 'is-success' : 'is-warning';
                const badgeText = candidate.available ? 'Deliverable' : 'Outside zone';
                const serviceZone = normalizeText(candidate.service_location || candidate.nearest_location || '');
                const metaParts = [
                    normalizeText(candidate.display_name || ''),
                    serviceZone !== '' ? (candidate.available ? `Zone: ${serviceZone}` : `Nearest: ${serviceZone}`) : '',
                    candidate.distance_km !== null && candidate.distance_km !== undefined ? `${candidate.distance_km} km` : ''
                ].filter(Boolean);

                button.innerHTML = `
                    <div class="mhnz-address-suggestion__head">
                        <span class="mhnz-address-suggestion__title">${normalizeText(candidate.location_name || candidate.city || 'Address result')}</span>
                        <span class="mhnz-address-suggestion__badge ${badgeClass}">${badgeText}</span>
                    </div>
                    <div class="mhnz-address-suggestion__meta">${metaParts.join(' · ')}</div>
                `;

                button.addEventListener('click', () => {
                    if (!candidate.available) {
                        this.setStatus(candidate.message || 'This address is outside our delivery boundary.', 'error');
                        return;
                    }

                    this.applyCandidate(candidate, 'search');
                });

                this.suggestionsElement.appendChild(button);
            });
        }

        notifyStateChange() {
            if (typeof this.config.onStateChange === 'function') {
                this.config.onStateChange(this);
            }
        }
    }

    window.MahinzoAddressBoundary = {
        createManager(config) {
            return new AddressBoundaryManager(config);
        }
    };
})();
