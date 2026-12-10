(function () {
    'use strict';
    if (window.DreamAgilityCheckInBootstrap) { return; }
    var token = '';
    var valid = false;
    try {
        var url = new URL(window.location.href);
        var tokens = url.searchParams.getAll('da_checkin');
        valid = tokens.length === 1 && /^[A-Za-z0-9._~-]{1,4096}$/.test(tokens[0]);
        token = valid ? tokens[0] : '';
        if (tokens.length) {
            url.searchParams.delete('da_checkin');
            window.history.replaceState(window.history.state, '', url.href);
        }
    } catch (error) {
        // Do not expose or send a capability if the browser cannot remove it from the URL.
        token = '';
        valid = false;
    }
    window.DreamAgilityCheckInBootstrap = {
        takeToken: function () {
            var value = valid ? token : '';
            token = '';
            valid = false;
            return value;
        }
    };
}());
