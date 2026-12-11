(function (global) {
    'use strict';

    const DEFAULT_COUNTRY_ORDER = ['my', 'sg', 'id', 'th', 'bn', 'cn', 'gb', 'us', 'au'];
    const TRUNK_ZERO_COUNTRIES = new Set([
        'my', 'sg', 'id', 'th', 'bn', 'cn', 'gb', 'au', 'jp', 'kr', 'in', 'ph', 'vn', 'tw', 'nz', 'de', 'fr'
    ]);

    function cleanCountryName(name) {
        return String(name || 'selected country').replace(/\s*\([^)]*\)\s*/g, ' ').trim() || 'selected country';
    }

    function normalizePhoneChars(val) {
        return String(val || '')
            .replace(/[\u2013\u2014–—]/g, '-')
            .replace(/[().]/g, ' ')
            .replace(/\s+/g, ' ')
            .replace(/-+/g, '-')
            .replace(/^[\s-]+|[\s-]+$/g, '');
    }

    function validateStrictCountryDigits(dialCode, digits) {
        if (!/^[1-9][0-9]{6,14}$/.test(digits)) {
            return false;
        }
        if (dialCode === '60') {
            const nat = digits.slice(2);
            if (!nat || nat.startsWith('0')) return false;
            return /^1[15][0-9]{8}$/.test(nat)
                || /^1[02-46-9][0-9]{7}$/.test(nat)
                || /^3[0-9]{8}$/.test(nat)
                || /^[4-79][0-9]{7}$/.test(nat)
                || /^8[2-9][0-9]{6}$/.test(nat);
        }
        if (dialCode === '65') {
            const nat = digits.slice(2);
            return /^[3689][0-9]{7}$/.test(nat);
        }
        if (dialCode === '1') {
            const nat = digits.slice(1);
            return /^[2-9][0-9]{2}[2-9][0-9]{6}$/.test(nat);
        }
        if (dialCode === '673') {
            const nat = digits.slice(3);
            return /^[2-578][0-9]{6}$/.test(nat);
        }
        if (dialCode === '66') {
            const nat = digits.slice(2);
            return /^[689][0-9]{8}$/.test(nat) || /^[2-7][0-9]{7}$/.test(nat);
        }
        if (dialCode === '62') {
            const nat = digits.slice(2);
            return /^[1-9][0-9]{7,11}$/.test(nat);
        }
        if (dialCode === '86') {
            const nat = digits.slice(2);
            return /^1[3-9][0-9]{9}$/.test(nat) || /^[2-9][0-9]{8,11}$/.test(nat);
        }
        if (dialCode === '44') {
            const nat = digits.slice(2);
            return /^[1-9][0-9]{8,9}$/.test(nat);
        }
        if (dialCode === '61') {
            const nat = digits.slice(2);
            return /^[23478][0-9]{8}$/.test(nat);
        }
        return true;
    }

    function buildInvalidMessage(iti, inputEl, countryData) {
        const iso2 = String((countryData && countryData.iso2) || '').toLowerCase();
        const dialCode = String((countryData && countryData.dialCode) || '');
        const countryName = cleanCountryName(countryData && countryData.name);
        const placeholder = (inputEl && inputEl.getAttribute('placeholder')) || '';

        if (iso2 === 'my') {
            return 'Please enter a valid Malaysia phone number without +60 or leading 0 (e.g. 12-345 6789 or 11-1234 5678).';
        }

        const utils = (global.intlTelInput && global.intlTelInput.utils) || global.intlTelInputUtils || null;
        const errEnum = utils && utils.validationError ? utils.validationError : null;
        const errCode = iti && typeof iti.getValidationError === 'function' ? iti.getValidationError() : null;

        if (errEnum && errCode === errEnum.TOO_SHORT) {
            return `Phone number is too short for ${countryName}${dialCode ? ` (+${dialCode})` : ''}.`;
        }
        if (errEnum && errCode === errEnum.TOO_LONG) {
            return `Phone number is too long for ${countryName}${dialCode ? ` (+${dialCode})` : ''}.`;
        }

        const example = placeholder ? ` (e.g. ${placeholder})` : '';
        return `Please enter a valid phone number for ${countryName}${dialCode ? ` (+${dialCode})` : ''}${example}.`;
    }

    function create(inputEl, options) {
        const opts = options || {};
        if (!inputEl) {
            return null;
        }

        const hintEl = opts.hintEl || null;
        const defaultHintColor = hintEl ? hintEl.style.color : '';
        let iti = null;
        let isNormalizing = false;
        let hintWarningTimer = null;

        function setInvalidVisual(isInvalid) {
            inputEl.classList.toggle('is-phone-invalid', Boolean(isInvalid));
            if (isInvalid) {
                inputEl.setAttribute('aria-invalid', 'true');
            } else {
                inputEl.removeAttribute('aria-invalid');
            }
        }

        function updateHint() {
            if (!hintEl || !iti) return;
            hintEl.style.color = defaultHintColor;
            const countryData = iti.getSelectedCountryData() || {};
            const iso2 = String(countryData.iso2 || '').toLowerCase();
            const countryName = cleanCountryName(countryData.name);
            const dialCode = String(countryData.dialCode || '');
            const placeholder = (inputEl.getAttribute('placeholder') || '').trim();
            const noZeroNote = TRUNK_ZERO_COUNTRIES.has(iso2) ? ' (no leading 0 or +)' : ' (no + country code)';
            if (dialCode && placeholder) {
                hintEl.textContent = `Format for ${countryName} (+${dialCode}): ${placeholder}${noZeroNote}`;
            } else if (dialCode) {
                hintEl.textContent = `Selected country code: +${dialCode}${noZeroNote}`;
            }
        }

        function flashHintWarning(msg) {
            if (!hintEl) return;
            if (hintWarningTimer) clearTimeout(hintWarningTimer);
            hintEl.textContent = msg;
            hintEl.style.color = '#dc2626';
            hintWarningTimer = setTimeout(() => {
                updateHint();
            }, 2600);
        }

        function formatAsNationalSubscriber(rawVal, countryData) {
            const iso2 = String((countryData && countryData.iso2) || '').toLowerCase();
            const dialCode = String((countryData && countryData.dialCode) || '');
            let val = String(rawVal || '').trim();
            if (!val) return '';

            if (val.startsWith('+')) {
                const dialRe = dialCode ? new RegExp('^\\+' + dialCode + '[\\s-]*') : /^\+\d+[\s-]*/;
                val = val.replace(dialRe, '').replace(/\+/g, '');
            } else if (val.includes('+')) {
                val = val.replace(/\+/g, '');
            }

            if (TRUNK_ZERO_COUNTRIES.has(iso2)) {
                val = val.replace(/^0+/, '');
            }
            return val.trim();
        }

        function sanitizeSeparateDialInput(allowCountryDetect, silent = false) {
            if (!iti || isNormalizing) return;
            isNormalizing = true;
            try {
                let raw = String(inputEl.value || '');
                if (!raw) return;

                if (raw.includes('+')) {
                    const trimmed = raw.trim();
                    const isInternationalPaste = allowCountryDetect && trimmed.startsWith('+') && trimmed.replace(/\D+/g, '').length >= 4;
                    if (isInternationalPaste) {
                        iti.setNumber(trimmed);
                    }
                    const updatedData = iti.getSelectedCountryData() || {};
                    const cleaned = formatAsNationalSubscriber(inputEl.value, updatedData);
                    inputEl.value = cleaned;
                    updateHint();
                    if (!silent && !isInternationalPaste) {
                        const dc = String(updatedData.dialCode || '');
                        const ph = (inputEl.getAttribute('placeholder') || '').trim();
                        flashHintWarning(`Country code${dc ? ` (+${dc})` : ''} is already selected — enter only ${ph || 'your local number'}.`);
                    }
                    return;
                }

                const currentData = iti.getSelectedCountryData() || {};
                const iso2 = String(currentData.iso2 || '').toLowerCase();
                if (TRUNK_ZERO_COUNTRIES.has(iso2) && /^\s*0/.test(raw)) {
                    inputEl.value = raw.replace(/^\s*0+/, '');
                    if (!silent) {
                        const dc = String(currentData.dialCode || '');
                        const ph = (inputEl.getAttribute('placeholder') || '').trim();
                        flashHintWarning(`Do not enter a leading 0 after +${dc}${ph ? ` — enter e.g. ${ph}` : ''}.`);
                    }
                }
            } finally {
                isNormalizing = false;
            }
        }

        if (typeof global.intlTelInput === 'function') {
            const initialRaw = String(inputEl.value || '').trim();
            iti = global.intlTelInput(inputEl, {
                initialCountry: opts.initialCountry || 'my',
                countryOrder: opts.countryOrder || DEFAULT_COUNTRY_ORDER,
                separateDialCode: true,
                strictMode: true,
                formatAsYouType: true,
                nationalMode: true,
                dropdownContainer: document.body
            });

            if (initialRaw !== '') {
                if (initialRaw.startsWith('+')) {
                    iti.setNumber(initialRaw);
                }
                sanitizeSeparateDialInput(false, true);
            }

            inputEl.addEventListener('keydown', (e) => {
                if (e.ctrlKey || e.metaKey || e.altKey) return;
                const countryData = iti.getSelectedCountryData() || {};
                const iso2 = String(countryData.iso2 || '').toLowerCase();
                const dc = String(countryData.dialCode || '');
                const ph = (inputEl.getAttribute('placeholder') || '').trim();

                if (e.key === '+') {
                    e.preventDefault();
                    flashHintWarning(`Country code${dc ? ` (+${dc})` : ''} is already selected — enter only ${ph || 'your local number'}.`);
                    return;
                }

                if (e.key === '0' && TRUNK_ZERO_COUNTRIES.has(iso2)) {
                    const selStart = typeof inputEl.selectionStart === 'number' ? inputEl.selectionStart : 0;
                    const selEnd = typeof inputEl.selectionEnd === 'number' ? inputEl.selectionEnd : 0;
                    const beforeCursor = inputEl.value.slice(0, selStart);
                    const replacesStart = selStart === 0 && selEnd >= 0;
                    if (replacesStart || /^\s*$/.test(beforeCursor)) {
                        e.preventDefault();
                        flashHintWarning(`Do not enter a leading 0 after +${dc}${ph ? ` — enter e.g. ${ph}` : ''}.`);
                    }
                }
            });

            inputEl.addEventListener('paste', (e) => {
                const pasted = (e.clipboardData && e.clipboardData.getData('text')) || '';
                if (!pasted) return;
                if (pasted.trim().startsWith('+')) {
                    e.preventDefault();
                    isNormalizing = true;
                    try {
                        iti.setNumber(pasted.trim());
                        const updatedData = iti.getSelectedCountryData() || {};
                        inputEl.value = formatAsNationalSubscriber(inputEl.value, updatedData);
                        updateHint();
                    } finally {
                        isNormalizing = false;
                    }
                    setInvalidVisual(false);
                    if (typeof opts.onInputChange === 'function') opts.onInputChange();
                    return;
                }
                setTimeout(() => sanitizeSeparateDialInput(false), 0);
            });

            inputEl.addEventListener('countrychange', () => {
                setInvalidVisual(false);
                sanitizeSeparateDialInput(false);
                updateHint();
                if (typeof opts.onInputChange === 'function') {
                    opts.onInputChange();
                }
            });

            setTimeout(updateHint, 0);
        }

        inputEl.addEventListener('input', () => {
            if (iti) {
                sanitizeSeparateDialInput(true);
            }
            setInvalidVisual(false);
            if (typeof opts.onInputChange === 'function') {
                opts.onInputChange();
            }
        });

        function validate() {
            const rawVal = (inputEl.value || '').trim();
            if (!rawVal) {
                setInvalidVisual(true);
                return { valid: false, message: 'Phone number is required.' };
            }

            if (iti) {
                const countryData = iti.getSelectedCountryData() || {};
                const iso2 = String(countryData.iso2 || '').toLowerCase();
                const dialCode = String(countryData.dialCode || '');

                if (rawVal.includes('+')) {
                    setInvalidVisual(true);
                    return {
                        valid: false,
                        message: `Do not enter +${dialCode || ''} inside the number box; select the country on the left and enter only your local number.`
                    };
                }

                if (TRUNK_ZERO_COUNTRIES.has(iso2) && rawVal.startsWith('0')) {
                    setInvalidVisual(true);
                    return {
                        valid: false,
                        message: `Do not include a leading 0 after +${dialCode} (enter e.g. ${(inputEl.getAttribute('placeholder') || '12-345 6789').trim()}).`
                    };
                }

                const utils = (global.intlTelInput && global.intlTelInput.utils) || global.intlTelInputUtils || null;
                const nf = utils && utils.numberFormat ? utils.numberFormat : null;

                let isLibValid = false;
                if (typeof iti.isValidNumber === 'function') {
                    isLibValid = Boolean(iti.isValidNumber());
                } else if (typeof iti.isValidNumberPrecise === 'function') {
                    isLibValid = Boolean(iti.isValidNumberPrecise());
                }

                const e164 = String(iti.getNumber() || '').trim();
                let formatted = (nf && nf.INTERNATIONAL) ? String(iti.getNumber(nf.INTERNATIONAL) || e164) : e164;
                formatted = normalizePhoneChars(formatted);

                const digits = e164.replace(/\D+/g, '');
                const passesCountryDigits = dialCode && digits.startsWith(dialCode)
                    ? validateStrictCountryDigits(dialCode, digits)
                    : /^[1-9][0-9]{6,14}$/.test(digits);

                if (!isLibValid || !e164.startsWith('+') || !passesCountryDigits) {
                    setInvalidVisual(true);
                    return {
                        valid: false,
                        message: buildInvalidMessage(iti, inputEl, countryData)
                    };
                }

                if (!/^\+[0-9][0-9 -]{7,20}$/.test(formatted)) {
                    const rest = dialCode && digits.startsWith(dialCode) ? digits.slice(dialCode.length) : '';
                    const compact = rest ? `+${dialCode} ${rest}` : `+${digits}`;
                    formatted = /^\+[0-9][0-9 -]{7,20}$/.test(compact) ? compact : `+${digits}`;
                }

                setInvalidVisual(false);
                return {
                    valid: true,
                    formatted,
                    country: iso2,
                    dialCode
                };
            }

            // Fallback when intl-tel-input CDN is unavailable
            const fallbackNorm = normalizePhoneChars(rawVal);
            const digits = fallbackNorm.replace(/\D+/g, '');
            let fallbackDial = '';
            if (digits.startsWith('60')) fallbackDial = '60';
            else if (digits.startsWith('65')) fallbackDial = '65';
            else if (digits.startsWith('1')) fallbackDial = '1';

            if (!fallbackNorm.startsWith('+') || !/^\+[0-9][0-9 -]{7,20}$/.test(fallbackNorm) || !validateStrictCountryDigits(fallbackDial, digits)) {
                setInvalidVisual(true);
                return {
                    valid: false,
                    message: 'Please enter a valid international phone number with country code (e.g. +60 12-345 6789).'
                };
            }

            setInvalidVisual(false);
            return {
                valid: true,
                formatted: fallbackNorm,
                country: '',
                dialCode: fallbackDial
            };
        }

        function setNumber(val) {
            setInvalidVisual(false);
            if (iti && typeof iti.setNumber === 'function') {
                isNormalizing = true;
                try {
                    iti.setNumber(String(val || ''));
                    const currentData = iti.getSelectedCountryData() || {};
                    inputEl.value = formatAsNationalSubscriber(inputEl.value, currentData);
                    updateHint();
                } finally {
                    isNormalizing = false;
                }
            } else {
                inputEl.value = String(val || '');
            }
        }

        function reset() {
            setInvalidVisual(false);
            inputEl.value = '';
            if (iti && typeof iti.setCountry === 'function') {
                iti.setCountry(opts.initialCountry || 'my');
                updateHint();
            }
        }

        return {
            iti,
            validate,
            setNumber,
            reset,
            clearError: () => setInvalidVisual(false)
        };
    }

    global.HomestayPhoneInput = { create };
})(window);
