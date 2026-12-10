(function () {
    'use strict';

    function start() {
        var panels = Array.prototype.slice.call(document.querySelectorAll('[data-da-check-in]'));
        if (!panels.length) { return; }
        var bootstrap = window.DreamAgilityCheckInBootstrap;
        var token = bootstrap && typeof bootstrap.takeToken === 'function' ? bootstrap.takeToken() : '';
        var config = window.DreamAgilityCheckInConfig || {};
        var endpoint = '';
        var inFlight = false;
        var complete = false;
        var disposed = false;
        var timer;
        var requestTimer;
        var controller;
        var run = 0;
        try {
            var target = new URL(config.endpoint);
            var local = ['localhost', '127.0.0.1', '[::1]'].indexOf(target.hostname) !== -1;
            if ((target.protocol === 'https:' || (target.protocol === 'http:' && local))
                && !target.username && !target.password && !target.search && !target.hash
                && target.pathname === '/api/reception/confirm') {
                endpoint = target.href;
            }
        } catch (error) { /* Missing configuration is rendered below. */ }

        function render(heading, message, retry, success) {
            panels.forEach(function (panel) {
                panel.querySelector('[data-da-check-in-heading]').textContent = heading;
                panel.querySelector('[data-da-check-in-status]').textContent = message;
                var button = panel.querySelector('[data-da-check-in-retry]');
                button.hidden = !retry;
                button.disabled = inFlight;
                panel.classList.toggle('da-check-in--confirmed', !!success);
                panel.setAttribute('aria-busy', inFlight ? 'true' : 'false');
            });
        }

        function fail(code) {
            inFlight = false;
            if (disposed) { return; }
            var finalErrors = {
                expired: 'This confirmation link has expired. Please ask reception to send a new email.',
                replaced: 'A newer confirmation email has been sent. Please open the latest email.',
                invalid: 'This confirmation link is not valid. Please ask reception to send a new email.'
            };
            if (finalErrors[code]) {
                token = '';
                render('Unable to confirm', finalErrors[code], false, false);
            } else if (code === 'refcodePending') {
                render('Still waiting to confirm', 'Your reference code is not ready. Please try again, or ask reception for help.', true, false);
            } else {
                render('We could not confirm yet', 'Please check your connection and try again. Your details have not been submitted again.', true, false);
            }
        }

        function referenceCode() {
            // Only a value supplied by the pixel on this page is accepted. Never use localStorage.
            var value = typeof window.daReferenceCode === 'string' ? window.daReferenceCode.trim() : '';
            return value && value.length <= 100 && !/[\x00-\x1f\x7f]/.test(value)
                && !/D47-4RR/i.test(value) ? value : '';
        }

        function send(reference, operation) {
            var requestController = new AbortController();
            var timeoutId = window.setTimeout(function () { requestController.abort(); }, 15000);
            controller = requestController;
            requestTimer = timeoutId;
            window.fetch(endpoint, {
                method: 'POST',
                credentials: 'omit',
                cache: 'no-store',
                referrerPolicy: 'no-referrer',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ token: token, referenceCode: reference }),
                signal: requestController.signal
            }).then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (body) {
                    return { response: response, body: body };
                });
            }).then(function (result) {
                if (disposed || operation !== run) { return; }
                if (result.response.ok && result.body.success === true && result.body.state === 'confirmed') {
                    complete = true;
                    inFlight = false;
                    token = '';
                    render('Email confirmed', 'Your check-in is confirmed. You can close this page and return to reception.', false, true);
                } else {
                    fail(result.body.code || (result.response.status === 410 ? 'expired' : 'unavailable'));
                }
            }).catch(function () {
                if (!disposed && operation === run) { fail('unavailable'); }
            }).finally(function () {
                // A BFCache restore may already have started a newer request. The old
                // aborted request must not remove its replacement's timeout/controller.
                window.clearTimeout(timeoutId);
                if (requestTimer === timeoutId) { requestTimer = undefined; }
                if (controller === requestController) { controller = undefined; }
            });
        }

        function attempt() {
            if (disposed || complete || inFlight) { return; }
            if (!token) {
                render('Open your confirmation email', 'Use the link in your latest confirmation email to confirm your check-in.', false, false);
                return;
            }
            if (!endpoint || !window.fetch || !window.AbortController) {
                render('Confirmation is unavailable', 'Please ask reception for help opening your confirmation page.', false, false);
                return;
            }
            inFlight = true;
            var operation = ++run;
            var deadline = Date.now() + 30000;
            render('Confirming your email', 'Please keep this page open while we confirm your check-in.', false, false);
            function waitForReference() {
                if (disposed || operation !== run) { return; }
                var reference = referenceCode();
                if (reference) { send(reference, operation); return; }
                if (Date.now() >= deadline) { fail('refcodePending'); return; }
                timer = window.setTimeout(waitForReference, 250);
            }
            waitForReference();
        }
        panels.forEach(function (panel) {
            panel.querySelector('[data-da-check-in-retry]').addEventListener('click', attempt);
        });
        window.addEventListener('pagehide', function () {
            disposed = true;
            inFlight = false;
            run++;
            window.clearTimeout(timer);
            window.clearTimeout(requestTimer);
            if (controller) { controller.abort(); }
        });
        window.addEventListener('pageshow', function (event) {
            if (event.persisted && disposed && !complete) { disposed = false; attempt(); }
        });
        attempt();
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start, { once: true }); }
    else { start(); }
}());
