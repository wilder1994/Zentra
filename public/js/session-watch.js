(function () {
    var loginUrl = document.querySelector('meta[name="session-login-url"]');
    var pingUrl = document.querySelector('meta[name="session-ping-url"]');
    if (!loginUrl || !pingUrl) {
        return;
    }

    var loginHref = loginUrl.getAttribute('content') || '';
    var pingHref = pingUrl.getAttribute('content') || '';
    if (!loginHref || !pingHref) {
        return;
    }

    var redirecting = false;
    var nativeFetch = window.fetch.bind(window);

    function isLoginPage() {
        var here = window.location.href.split('#')[0];
        var loginBase = loginHref.split('#')[0];
        return here === loginBase || here.indexOf(loginBase) === 0;
    }

    function goLogin() {
        if (redirecting || isLoginPage()) {
            return;
        }
        redirecting = true;
        window.location.reload();
    }

    function isAuthFailure(status) {
        return status === 401 || status === 419;
    }

    window.fetch = function () {
        return nativeFetch.apply(window, arguments).then(function (response) {
            if (isAuthFailure(response.status)) {
                goLogin();
            }
            return response;
        });
    };

    function attachAxios() {
        if (!window.axios || !window.axios.interceptors || window.axios.__sessionWatch) {
            return;
        }
        window.axios.__sessionWatch = true;
        window.axios.interceptors.response.use(function (response) {
            return response;
        }, function (error) {
            if (error && error.response && isAuthFailure(error.response.status)) {
                goLogin();
            }
            return Promise.reject(error);
        });
    }

    attachAxios();
    document.addEventListener('DOMContentLoaded', attachAxios);

    var nativeOpen = XMLHttpRequest.prototype.open;
    XMLHttpRequest.prototype.open = function () {
        this.addEventListener('load', function () {
            if (isAuthFailure(this.status)) {
                goLogin();
            }
        });
        return nativeOpen.apply(this, arguments);
    };

    function ping() {
        if (document.visibilityState === 'hidden' || redirecting) {
            return;
        }
        attachAxios();
        nativeFetch(pingHref, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            }
        }).then(function (response) {
            if (isAuthFailure(response.status) || response.redirected) {
                goLogin();
            }
        }).catch(function () {});
    }

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            ping();
        }
    });
    window.addEventListener('pageshow', ping);
    window.addEventListener('focus', ping);
    ping();
    window.setInterval(ping, 60000);
})();
