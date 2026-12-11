(function (global) {
    'use strict';

    const DEFAULT_COUNTRY_ORDER = ['my', 'sg', 'id', 'th', 'bn', 'cn', 'gb', 'us', 'au'];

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
            return 'Please enter a valid Malaysia phone number (e.g. 012-345 6789 or 011-1234 5678).';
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

        const example = placeholder ? ` (e.g. ${dialCode ? `+${dialCode} ` : ''}${placeholder})` : '';
        return `Please enter a valid phone number for ${countryName}${example}.`;
    }

    function create(inputEl, options) {
        const opts = options || {};
        if (!inputEl) {
            return null;
        }

        const hintEl = opts.hintEl || null;
        let iti = null;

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
            const countryData = iti.getSelectedCountryData() || {};
            const countryName = cleanCountryName(countryData.name);
            const dialCode = String(countryData.dialCode || '');
            const placeholder = (inputEl.getAttribute('placeholder') || '').trim();
            if (dialCode && placeholder) {
                hintEl.textContent = `Format for ${countryName} (+${dialCode}): ${placeholder}`;
            } else if (dialCode) {
                hintEl.textContent = `Selected country code: +${dialCode}`;
            }
        }

        if (typeof global.intlTelInput === 'function') {
            iti = global.intlTelInput(inputEl, {
                initialCountry: opts.initialCountry || 'my',
                countryOrder: opts.countryOrder || DEFAULT_COUNTRY_ORDER,
                separateDialCode: true,
                strictMode: true,
                formatAsYouType: true,
                nationalMode: true,
                dropdownContainer: document.body
            });

            inputEl.addEventListener('countrychange', () => {
                setInvalidVisual(false);
                updateHint();
                if (typeof opts.onInputChange === 'function') {
                    opts.onInputChange();
                }
            });

            setTimeout(updateHint, 0);
        }

        inputEl.addEventListener('input', () => {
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
                iti.setNumber(String(val || ''));
                updateHint();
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
