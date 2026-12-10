(function () {
    'use strict';
    var config = window.DreamAgilityWebsiteCheckInConfig || {};
    var states = new Map();
    var disposed = false;
    var endpoint = '';
    var license = '';
    try {
        var target = new URL(config.endpoint);
        var local = ['localhost', '127.0.0.1', '[::1]'].indexOf(target.hostname) !== -1;
        if ((target.protocol === 'https:' || (target.protocol === 'http:' && local))
            && !target.username && !target.password && !target.search && !target.hash
            && target.pathname === '/api/reception/website-check-in') { endpoint = target.href; }
        if (config.licenseMap && !config.license) {
            var map = typeof config.licenseMap === 'string' ? JSON.parse(config.licenseMap) : config.licenseMap;
            if (map && typeof map === 'object' && !Array.isArray(map)) {
                var hostname = window.location.hostname;
                var wildcard = Object.keys(map).find(function (key) { return key.charAt(0) === '*' && hostname.endsWith(key.substring(1)); });
                license = map[hostname] || (wildcard ? map[wildcard] : '');
            }
        } else { license = config.license; }
        license = typeof license === 'string' ? license.trim() : '';
    } catch (error) { /* Invalid settings fail closed when the form is submitted. */ }

    function checkInForm(element) {
        var form = element && element.closest ? element.closest('form') : null;
        return form && (form.matches('.check-in-form') || form.closest('.check-in-form')) ? form : null;
    }

    function stateFor(form) {
        if (!states.has(form)) { states.set(form, { busy: false, complete: false, operation: 0, request: null, controls: [] }); }
        return states.get(form);
    }

    function render(form, message) {
        var status = form.querySelector('[data-da-website-check-in-status]');
        if (!status) {
            status = document.createElement('p');
            status.setAttribute('data-da-website-check-in-status', '');
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            form.appendChild(status);
        }
        status.textContent = message;
        form.setAttribute('aria-busy', stateFor(form).busy ? 'true' : 'false');
    }

    function showConfirmation(form) {
        var confirmation = document.createElement('section');
        confirmation.className = 'da-website-check-in-confirmation';
        confirmation.setAttribute('data-da-website-check-in-confirmation', '');
        confirmation.setAttribute('role', 'status');
        confirmation.setAttribute('aria-live', 'polite');
        confirmation.setAttribute('aria-atomic', 'true');
        confirmation.tabIndex = -1;
        confirmation.innerHTML = '<div class="da-website-check-in-confirmation__mark" aria-hidden="true"><svg viewBox="0 0 48 48" focusable="false"><circle cx="24" cy="24" r="21" fill="none" stroke="currentColor" stroke-width="3"/><path d="m14 24 7 7 14-15" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg></div>'
            + '<h2>Checked In!</h2><p>Your details have been passed to reception.</p>';
        form.insertAdjacentElement('afterend', confirmation);
        form.hidden = true;
        form.setAttribute('data-da-website-check-in-complete', '');
        form.setAttribute('aria-busy', 'false');
        if (form.hasAttribute('data-da-check-in-shortcode')) {
            var container = form.closest('.da-website-check-in');
            var intro = container && container.querySelector('[data-da-website-check-in-intro]');
            if (intro) { intro.hidden = true; }
        }
        confirmation.focus();
    }

    function controls(form, state, locked, retry) {
        if (locked && !state.controls.length) {
            state.controls = Array.prototype.map.call(form.querySelectorAll('input, textarea, select, button'), function (control) {
                return { control: control, disabled: control.disabled };
            });
        }
        state.controls.forEach(function (saved) {
            var submit = saved.control.type === 'submit' || saved.control.type === 'image';
            saved.control.disabled = locked ? (retry && submit ? saved.disabled : true) : saved.disabled;
        });
        if (!locked) { state.controls = []; }
    }

    function referenceCode() {
        // Only the current pixel's reference is eligible; never use stale localStorage or a form field.
        var value = typeof window.daReferenceCode === 'string' ? window.daReferenceCode.trim() : '';
        return value && value.length <= 100 && !/[\x00-\x1f\x7f]/.test(value) && !/D47-4RR/i.test(value) ? value : '';
    }

    function field(form, role) {
        var matches = Array.prototype.slice.call(form.querySelectorAll('.da-check-in-' + role));
        var inputs = [];
        matches.forEach(function (match) {
            var candidates = match.matches('input') ? [match] : Array.prototype.slice.call(match.querySelectorAll('input'));
            candidates.forEach(function (input) { if (inputs.indexOf(input) === -1) { inputs.push(input); } });
        });
        return inputs.length === 1 && !inputs[0].disabled ? inputs[0] : null;
    }

    function requestId() {
        if (window.crypto && typeof window.crypto.randomUUID === 'function') { return window.crypto.randomUUID(); }
        if (!window.crypto || !window.crypto.getRandomValues) { return ''; }
        var bytes = new Uint8Array(16);
        window.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 15) | 64; bytes[8] = (bytes[8] & 63) | 128;
        var hex = Array.prototype.map.call(bytes, function (value) { return value.toString(16).padStart(2, '0'); }).join('');
        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    function failure(form, state, code, definitive) {
        state.busy = false;
        // An uncertain network/server response might already have created the lead. Keep the exact
        // request and lock its details so retrying cannot accidentally create a second submission.
        if (definitive) { state.request = null; controls(form, state, false); }
        else { controls(form, state, true, true); }
        var messages = {
            invalid: 'Check your name, email and phone number, then try again.',
            invalidPhone: 'Enter a valid phone number, including the country code if needed.',
            countryCodeRequired: 'Include the country code in your phone number, for example +44.',
            forbidden: 'Check-in is unavailable for this website. Please ask reception for help.',
            notConfigured: 'Website check-in is not set up yet. Please ask reception for help.',
            refcodePending: 'Your reference code is not ready. Please try again, or ask reception for help.',
            conflict: 'This submission could not be retried. Please ask reception to check your details.',
            rateLimited: 'Please wait a moment before trying again.'
        };
        render(form, messages[code] || 'We could not confirm receipt. Please try again to send the same details, or ask reception for help.');
    }

    function send(form, state, operation) {
        var controller = new AbortController();
        var timeout = window.setTimeout(function () { controller.abort(); }, 15000);
        state.controller = controller;
        state.requestTimer = timeout;
        window.fetch(endpoint, {
            method: 'POST', credentials: 'omit', cache: 'no-store', referrerPolicy: 'no-referrer',
            headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(state.request), signal: controller.signal
        }).then(function (response) {
            return response.json().catch(function () { return {}; }).then(function (body) { return { response: response, body: body }; });
        }).then(function (result) {
            if (disposed || operation !== state.operation) { return; }
            if (result.response.ok && result.body.success === true && result.body.state === 'received') {
                state.busy = false; state.complete = true; state.request = null;
                controls(form, state, true);
                form.querySelectorAll('.da-check-in-name, .da-check-in-email, .da-check-in-phone').forEach(function (element) {
                    if (element.matches('input')) { element.value = ''; }
                    else { element.querySelectorAll('input').forEach(function (input) { input.value = ''; }); }
                });
                showConfirmation(form);
            } else {
                var definitive = [400, 403, 429].indexOf(result.response.status) !== -1;
                failure(form, state, result.body.code, definitive);
            }
        }).catch(function () {
            if (!disposed && operation === state.operation) { failure(form, state, 'unavailable', false); }
        }).finally(function () {
            window.clearTimeout(timeout);
            if (state.controller === controller) { state.controller = null; }
            if (state.requestTimer === timeout) { state.requestTimer = null; }
        });
    }

    function submit(form) {
        var state = stateFor(form);
        if (disposed || state.busy || state.complete) { return; }
        if (!endpoint || !license || license.length > 200 || !window.fetch || !window.AbortController) {
            render(form, 'Check-in is unavailable. Please ask reception for help.'); return;
        }
        if (!state.request) {
            var name = field(form, 'name'), email = field(form, 'email'), phone = field(form, 'phone');
            if (!name || !email || !phone || name === email || name === phone || email === phone) {
                render(form, 'This check-in form is not configured correctly. Please ask reception for help.'); return;
            }
            if (!form.reportValidity()) { return; }
            var fullName = name.value.trim(), emailAddress = email.value.trim(), phoneNumber = phone.value.trim();
            if (!fullName || fullName.length > 150 || !emailAddress || emailAddress.length > 254
                || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailAddress) || !phoneNumber || phoneNumber.length > 80) {
                render(form, 'Enter your full name, a valid email address and your phone number.'); return;
            }
            var id = requestId();
            if (!id) { render(form, 'Check-in is unavailable in this browser. Please ask reception for help.'); return; }
            state.request = { licenseKey: license, referenceCode: '', fullName: fullName, email: emailAddress, phoneNumber: phoneNumber, requestId: id };
        }
        state.busy = true;
        controls(form, state, true);
        render(form, 'Sending your check-in. Please keep this page open.');
        var operation = ++state.operation;
        var deadline = Date.now() + 30000;
        function waitForReference() {
            if (disposed || operation !== state.operation) { return; }
            var reference = state.request.referenceCode || referenceCode();
            if (reference) { state.request.referenceCode = reference; send(form, state, operation); return; }
            if (Date.now() >= deadline) { failure(form, state, 'refcodePending', true); return; }
            state.timer = window.setTimeout(waitForReference, 250);
        }
        waitForReference();
    }

    // A marked form belongs to this flow. Stop ordinary form/booking handlers and legacy pixel
    // da-submit click tracking, while leaving other forms and non-submit controls untouched.
    window.addEventListener('submit', function (event) {
        var form = checkInForm(event.target);
        if (!form) { return; }
        event.preventDefault(); event.stopImmediatePropagation(); submit(form);
    }, true);
    window.addEventListener('click', function (event) {
        var button = event.target.closest ? event.target.closest('button, input[type="submit"], input[type="image"]') : null;
        if (button && (button.type === 'submit' || button.type === 'image') && checkInForm(button)) {
            event.stopImmediatePropagation();
        }
    }, true);
    // A missing/blocked script must leave the shortcode unable to submit contact details.
    function enableShortcodes() {
        if (!endpoint || !license || license.length > 200 || !window.fetch || !window.AbortController
            || !window.crypto || !window.crypto.getRandomValues) { return; }
        document.querySelectorAll('[data-da-check-in-shortcode]').forEach(function (form) {
            if (states.has(form)) { return; }
            stateFor(form);
            var button = form.querySelector('[data-da-website-check-in-submit]');
            if (button) { button.disabled = false; }
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', enableShortcodes, { once: true }); }
    else { enableShortcodes(); }
    if (window.MutationObserver) {
        new MutationObserver(enableShortcodes).observe(document.documentElement, { childList: true, subtree: true });
    }
    window.addEventListener('pagehide', function () {
        disposed = true;
        states.forEach(function (state) {
            state.operation++; state.busy = false;
            window.clearTimeout(state.timer); window.clearTimeout(state.requestTimer);
            if (state.controller) { state.controller.abort(); }
        });
    });
    window.addEventListener('pageshow', function (event) {
        if (!event.persisted) { return; }
        disposed = false;
        states.forEach(function (state, form) {
            if (!state.complete && state.request) { failure(form, state, 'unavailable', false); }
        });
    });
}());
