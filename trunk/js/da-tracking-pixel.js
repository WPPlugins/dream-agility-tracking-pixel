(function ()
{
    //#region Settings

    const DEBUG = false;

    //#endregion

    //#region Parameter_Init

    AWS.config.region = 'eu-west-1'; // Region
    AWS.config.credentials = new AWS.CognitoIdentityCredentials({
        IdentityPoolId: 'eu-west-1:4389f738-6393-4195-bd40-30d81e3503ae',
    });

    let db = new AWS.DynamoDB({ apiVersion: '2012-08-10' });

    const beaconURL = 'https://efof5el2q2.execute-api.eu-west-1.amazonaws.com/beta/tracking_pixel_errors_tracker';

    //#endregion

    //#region Core_Logic

    const defaultErrorCode = "DAT-D47-4RR";

    function licenseChanged() {
        log("license changed");
        let referenceElement = document.getElementById("callQuoteNumber");
        referenceElement.style.zIndex += 1000;
        if (_daRefCodesLicense != null && window.navigator.onLine) {
            _daGetReferenceCode(function (code) {
                if (code != null && code.length != 0) {
                    referenceElement.innerHTML = code;
                } else {
                    referenceElement.innerHTML = defaultErrorCode;
                }
            });
        } else {
            referenceElement.innerHTML = defaultErrorCode;
        }
    }

    function generateFakeGclid(isMap) {
        const clickId = [...Array(50)].map(() => 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789'.charAt(Math.floor(Math.random() * 62))).join('');
        return isMap ? `maps:${clickId}` : `test:${clickId}:test`;
    }

    function setLicense(newLicense) {
        if (newLicense != "") {
            _daRefCodesLicense = newLicense;
            log("License set");
        }
    }

    function hasStoredClickId() {
        const storedData = JSON.parse(localStorage.getItem("dreamagility_refcode_gclid"));
        log(`checking StoredData: ${JSON.stringify(storedData)}`);
        if (!storedData) return false;
        if (storedData.gclid) return !storedData.gclid.startsWith("test:");
        return !!storedData.mclid;
    }

    function getOrSetRefCodeGclid() {
        if (window.navigator.onLine) {
            log("Browser is online");
            log("Getting or setting ref code gclid");

            // Check for  valid currently stored click id
            const hasClickId = hasStoredClickId();

            //Regex Searching for things
            const searchParams = new URLSearchParams(window.location.search);

            let marketplace = 'dreamAgility';
            let clickId = null;

            log(`Already has clickData: ${hasClickId}`);

            if (searchParams.has('gclid')) {
                marketplace = 'google';
                clickId = searchParams.get('gclid');
            } else if (searchParams.has('msclkid')) {
                marketplace = 'bing';
                clickId = searchParams.get('msclkid');
            } else if (!hasClickId && searchParams.has('calid')) {
                marketplace = 'maps';
                clickId = searchParams.get('calid');
            } else if (searchParams.has('testid')) {
                clickId = searchParams.get('testid');
            }

            switch (marketplace) {
                case 'google':
                   localStorage.setItem("dreamagility_refcode_gclid", JSON.stringify({
                        gclid: clickId,
                        timestamp: (new Date).getTime()
                    }));
                    break;
                case 'bing':
                    localStorage.setItem("dreamagility_refcode_gclid", JSON.stringify({
                        mclid: clickId,
                        timestamp: (new Date).getTime()
                    }));
                    break;
                case 'maps':
                    localStorage.setItem("dreamagility_refcode_gclid", JSON.stringify({
                        calid: generateFakeGclid(true),
                        timestamp: (new Date).getTime()
                    }));
                    break;
                default:
                    if (!checkStorage("dreamagility_refcode_gclid")) {
                        localStorage.setItem("dreamagility_refcode_gclid", JSON.stringify({
                            testid: generateFakeGclid(false),
                            timestamp: (new Date).getTime()
                        }));
                    }
            }
        } else {
            log("Browser is offline", true);
            document.getElementById("callQuoteNumber").innerHTML = defaultErrorCode;
        }
    }

    function _daGetReferenceCode(callback, retryCount=1) {
        log("Getting Ref Code");

        const storedData = JSON.parse(localStorage.getItem('dreamagility_refcode_gclid'));
        if (!!storedData) {
            const marketplace = getMarketplace(storedData);

            // Returns undefined after removing stored refcode_gclid if longer than 90 days ago
            const currDate = new Date();
            let oldDate = new Date(storedData.timestamp);
            oldDate.setDate(oldDate.getDate() + 90);
            if (currDate > oldDate) return void localStorage.removeItem("dreamagility_refcode_gclid");

            const requestPayload = {
                gclid: (storedData.gclid) ? storedData.gclid : (storedData.mclid) ? storedData.mclid : (storedData.calid) ? storedData.calid : storedData.testid,
                marketplace: marketplace,
                license: _daRefCodesLicense
            };

            let request = new XMLHttpRequest();
            request.withCredentials = false;
            request.addEventListener("readystatechange", function () {
                if (this.readyState === 4) {
                    if (this.status === 200) {
                        const response = JSON.parse(this.responseText);
                        if (response.errorMessage) {
                            if (response.errorMessage.startsWith("License")) {
                                callback(defaultErrorCode);
                            } else if (response.errorMessage.startsWith("RESET")) {
                                callback(defaultErrorCode);
                                return void localStorage.removeItem("dreamagility_refcode_gclid");
                            } else {
                                const params = {
                                    AttributesToGet: [
                                        "codeTemplate"
                                    ],
                                    TableName: 'licenses_refcodes',
                                    Key: {
                                        "license": {
                                            "S": _daRefCodesLicense
                                        }
                                    }
                                };

                                db.getItem(params, function (err, data) {
                                    if (err) {
                                        navigator.sendBeacon(beaconURL,JSON.stringify({
                                            'url':getCurrentURL(),
                                            'message':"Failed to get code template, using " + defaultErrorCode,
                                            'browser':getBrowser(),
                                            'os': isMobile() ? getMobileOS() : getOS()
                                        }));
                                        callback(defaultErrorCode);
                                    } else {
                                        if (data) {
                                            e(changeRefCode(data.Item));
                                        } else {
                                            navigator.sendBeacon(beaconURL,JSON.stringify({
                                                'url':getCurrentURL(),
                                                'message':"Failed to get code template, using " + defaultErrorCode,
                                                'browser':getBrowser(),
                                                'os': isMobile() ? getMobileOS() : getOS()
                                            }));
                                            callback(defaultErrorCode);
                                        }
                                    }
                                });
                            }
                        } else {
                            callback(response.referenceCode)
                        }
                    } else {
                        navigator.sendBeacon(beaconURL,JSON.stringify({
                            'url':getCurrentURL(),
                            'message':"Failed to get code, using " + defaultErrorCode,
                            'browser':getBrowser(),
                            'os': isMobile() ? getMobileOS() : getOS()
                        }));
                        callback(defaultErrorCode);
                    }
                }
            });
            request.open("POST", "https://th5p9nuvnh.execute-api.eu-west-1.amazonaws.com/prod/refcodes", true),
            request.setRequestHeader("content-type", "application/json"),
            request.send(JSON.stringify(requestPayload));
        } 
        else if (retryCount < 3) {
            setTimeout(function ()
            {
                log("Retry getting ref code");
                getOrSetRefCodeGclid();
                _daGetReferenceCode(callback, ++retryCount);
            }, 1500 * retryCount);
        } else {
            navigator.sendBeacon(beaconURL,JSON.stringify({
                'url':getCurrentURL(),
                'message':"Failed to get code, using " + defaultErrorCode,
                'browser':getBrowser(),
                'os': isMobile() ? getMobileOS() : getOS()
            }));
            callback(defaultErrorCode);
            log("Failed to get ref code", true);
        }
    }

    function changeRefCode(data) {
        let codeTemplate = data.codeTemplate.S.trim();
        let index = 4;
        let defaultChar;
        while (codeTemplate.indexOf('#') !== -1) {
            defaultChar = defaultErrorCode.charAt(index);
            if (defaultChar == '-') {
                index++;
                continue;
            }
            codeTemplate = codeTemplate.replace('#', defaultChar);
            index++;
        }
        return codeTemplate;
    }

    //#endregion

    //#region Utility

    function checkStorage(item) {
        return localStorage.getItem(item) !== null;
    }

    function getMarketplace(clickData) {
        if (clickData.mclid && !clickData.mclid.startsWith('test:')) return "bing";
        if (clickData.gclid && !clickData.gclid.startsWith('test:')) return "google";
        if (clickData.calid && !clickData.calid.startsWith('test:')) return "maps";
        return "dreamAgility";
    }

    function getCurrentURL () {
        return window.location.href
    }

    function getBrowser() {
        const browser = (function() {
            const  test = function(regexp) {return regexp.test(window.navigator.userAgent)}
            switch (true) {
                case test(/edg/i): return "Microsoft Edge";
                case test(/trident/i): return "Microsoft Internet Explorer";
                case test(/firefox|fxios/i): return "Mozilla Firefox";
                case test(/opr\//i): return "Opera";
                case test(/ucbrowser/i): return "UC Browser";
                case test(/samsungbrowser/i): return "Samsung Browser";
                case test(/chrome|chromium|crios/i): return "Google Chrome";
                case test(/safari/i): return "Apple Safari";
                default: return "Unknown";
            }
        })();
        return browser;
    }

    function isMobile() {
        let isMobile =false;
        if (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent)) {
            isMobile = true;
        }
        return isMobile;
    }

    function getOS() {
        let OS = "Unknown";
        if (navigator.userAgent.indexOf("Win")!=-1) OS="Windows";
        if (navigator.userAgent.indexOf("Mac")!=-1) OS="MacOS";
        if (navigator.userAgent.indexOf("X11")!=-1) OS="UNIX";
        if (navigator.userAgent.indexOf("Linux")!=-1) OS="Linux";
        return OS;
    }

    function getMobileOS() {
        const userAgent = navigator.userAgent || window.opera;
        if (/windows phone/i.test(userAgent)) return "Windows Phone";
        if (/android/i.test(userAgent)) return "Android";
        if (/iPad|iPhone|iPod/.test(userAgent) && !window.MSStream) return "iOS";
        return "Unknown";
    }

    function dreamagility_utility_getWindowWidth() {
        return Math.max(
            document.body.scrollWidth,
            document.documentElement.scrollWidth,
            document.body.offsetWidth,
            document.documentElement.offsetWidth,
            document.documentElement.clientWidth
        );
    }

    function dreamagility_centerWidget() {
        const widget = document.getElementById("dreamagility_ReferenceCodeWidget");
        if (widget !== null && widget !== undefined) {
            const pageWidth = parseInt(dreamagility_utility_getWindowWidth());
            const widgetWidth = parseInt(widget.clientWidth);
            const widgetLeft = ((Math.floor((pageWidth / 2) - (widgetWidth / 2)))).toString() + "px";
            widget.style.left = widgetLeft;
        } else {
            setTimeout(function () { dreamagility_centerWidget();}, 100);
        }
    }

    function log(message, error=false) {
        if (DEBUG && error) console.error(message);
        if (DEBUG) console.log(message);
    }

    //#endregion

    //#region On_Script_Load

    getOrSetRefCodeGclid();
    let _daRefCodesLicense = document.currentScript.getAttribute("license");

    let widget_ele = document.getElementById("dreamagility_ReferenceCodeWidget");
    if (typeof (widget_ele) != 'undefined' && widget_ele != null) {
        document.body.appendChild(widget_ele);

        let da_license_alignment = document.getElementById('da_license_alignment').value;
        if (da_license_alignment === 'center') {
            dreamagility_centerWidget();
            window.onresize = function ()
            {
                dreamagility_centerWidget();
            }
        }

        let da_license_tracking = document.getElementById('da_license_tracking').value;
        setLicense(da_license_tracking);
        licenseChanged();
    }

    //#endregion
})();