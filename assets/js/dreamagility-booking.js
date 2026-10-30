jQuery(document).ready(function ($) {
    const config = window.dreamagilityBooking || {};
    const initialized = new WeakSet();

    function initializeForm(form, setup) {
        const fields = setup.fields;
        const controls = {};
        // A class can live on the input itself or its Forminator field wrapper.
        // Match the saved field name as well, keeping browser and PHP validation aligned.
        for (const [role, name] of Object.entries(fields)) {
            const markers = $(form).find('.' + config.classes[role]);
            const candidates = markers.filter('input, select, textarea')
                .add(markers.find('input, select, textarea'))
                .filter(function () { return this.name === name; });
            if (candidates.length !== 1) {
                console.warn('Dream Agility booking: a named field is missing or duplicated. Check the class guide in Settings > Dream Agility.');
                return;
            }
            controls[role] = candidates;
        }
        $(form).addClass('dreamagility-booking-form');
        const timeField = controls.time || $();
        const eventTypeField = controls['class'] || $();
        const dateField = controls.date || $();
        var da_tracking_pixel_license;
        var debugLogging = false;

        var timetableURL;
        var events;
        let availabilityVersion = 0;

        async function fetchTimetable() {
            try {
                const response = await fetch(timetableURL);
                if (!response.ok) {
                    throw new Error(`Response status: ${response.status}`);
                }

                if (debugLogging) {
                    console.log("Dream Agility timetable retrieved");
                }

                const csvText = await response.text();

                if (debugLogging) {
                    console.log("Dream Agility timetable parsed");
                }

                if (!csvText) {
                    throw new Error(`No data was returned`);
                }

                const lines = csvText.trim().split('\n');
                const [header, ...rows] = lines.map(line =>
                    line.split(/,(?=(?:(?:[^"]*"){2})*[^"]*$)/) //Separates out time values per day (splits by commas not in quotes)
                        .map(s => s.replace(/^"|"$/g, '').trim())); //Removes the quotes after values have been separated

                const fetchedEvents = Object.create(null);

                rows.forEach(row => {
                    const eventName = row[0]; //First value row becomes is the event name
                    fetchedEvents[eventName] = Object.create(null);

                    header.slice(1).forEach((headerName, i) => {
                        if (headerName === "LENGTH") {
                            fetchedEvents[eventName][headerName] = parseInt(row[i + 1], 10);
                        }
                        else if(headerName === "COLOUR"){
                            var colourId = parseInt(row[i + 1], 10);
                            fetchedEvents[eventName][headerName] = isNaN(colourId) ? null : colourId;
                        }
                        else{
                            fetchedEvents[eventName][headerName] = [];
                            const times = row[i + 1] ? row[i + 1].split(',').map(time => time.trim()) : []; //Splits out each of the times by the commas
                            times.forEach(time => {
                                if (isValidTime(time)) {
                                    fetchedEvents[eventName][headerName].push(time);
                                }
                            });
                        }
                    });
                });

                if (debugLogging) {
                    console.log("Dream Agility class options loaded");
                }

                events = fetchedEvents;
                setEventTypes();
                return true;
            } catch (error) {
                console.log("Timetable could not be retrieved")

                if (debugLogging) {
                    console.log("Dream Agility timetable request failed");
                }
                return false;
            }
        }

        function isValidTime(timeStr) {
            const match = isValidFormat(timeStr);

            if (!match) {
                if (debugLogging) {
                    console.log("Invalid time format");
                }
                return false;
            }

            let [_, hour, minutes, period] = match;

            hour = parseInt(hour, 10);

            if (hour > 12 || hour < 1 || Number(minutes) > 59) {
                return false
            }
            else {
                return true
            }
        }

        function isValidFormat(timeStr) {
            // Extract the components of the time (hours, minutes, and AM/PM)
            const timePattern = /^(\d{1,2}):(\d{2})\s*(AM|PM)$/i;
            return timeStr.match(timePattern);
        }

        function convertTo24Hour(timeStr) {
            const match = isValidFormat(timeStr);

            if (!match) {
                return "Invalid time format";
            }

            let [_, hour, minutes, period] = match;

            hour = parseInt(hour, 10);

            // Convert to 24-hour format
            if (period.toUpperCase() === "PM" && hour !== 12) {
                hour += 12;
            } else if (period.toUpperCase() === "AM" && hour === 12) {
                hour = 0;
            }

            // Format the hour and minutes to be always two digits
            const hourStr = hour < 10 ? "0" + hour : hour;
            return `${hourStr}:${minutes}`;
        }

        function convertTo12Hour(time24) {
            // Split the input into hours and minutes
            let [hours, minutes] = time24.split(':').map(Number);

            // Determine AM or PM
            const period = hours >= 12 ? 'PM' : 'AM';

            hours = hours % 12 || 12;

            const formattedHours = hours.toString().padStart(2, '0');
            const formattedMinutes = minutes.toString().padStart(2, '0');

            // Return the formatted time
            return `${formattedHours}:${formattedMinutes} ${period}`;
        }

        function getDay(dateString) {
            const dayNames = ["SUN", "MON", "TUE", "WED", "THU", "FRI", "SAT"];
            const dateArray = String(dateString).split(`/`);
            if (dateArray.length !== 3) return undefined;
            const yyyy = dateArray[2];
            const mm = dateArray[0].padStart(2, '0');
            const dd = dateArray[1].padStart(2, '0');

            var date = new Date(`${yyyy}-${mm}-${dd}`);
            return dayNames[date.getUTCDay()];
        }



        async function filterTime() {
            const version = ++availabilityVersion;
            timeField.empty().append(new Option('Select Time', '')).prop('disabled', true);
            timeField.closest('.forminator-field-select').addClass('disabled-field');
            const name = eventTypeField.val();
            const date = dateField.val();
            const schedule = events[name];
            if (!schedule || !date) return;
            const times = (schedule[getDay(date)] || []).map(convertTo24Hour);
            try {
                const available = await checkAvailability(times, schedule.LENGTH);
                if (version !== availabilityVersion || !form.isConnected) return;
                // Ignore malformed or unrelated times returned by the availability service.
                available.filter(time => times.includes(time)).forEach(time => {
                    timeField.append(new Option(convertTo12Hour(time), time));
                });
                timeField.prop('disabled', false);
                timeField.closest('.forminator-field-select').removeClass('disabled-field');
            } catch (error) {
                if (version !== availabilityVersion) return;
                timeField.empty().append(new Option('Times unavailable — select the date again', ''));
                if (debugLogging) console.log('Dream Agility availability check failed');
            }
        }

        function setEventTypes() {
            for (let index = 0; index < eventTypeField.length; index++) {

                $(eventTypeField[index]).empty();
                $(eventTypeField[index]).append('<option value="">Select Class</option>'); // Add placeholder option

                const eventNames = Object.keys(events);

                eventNames.forEach(name => {
                    $(eventTypeField[index]).append(new Option(name, name));
                });
            }
        }

        function setAvailableDates(){
            if ($(eventTypeField).val()){
                let schedule = events[`${$(eventTypeField).val()}`]
                if (typeof dateField.datepicker === 'function') {
                    dateField.datepicker('option', 'beforeShowDay', getAllowedDaysBasedOnSchedule(schedule));
                }

                if (debugLogging) {
                    console.log("Dream Agility allowed dates updated");
                }
            }
        }

        function getAllowedDaysBasedOnSchedule(schedule) {
            return function (date) {
                const day = date.getDay();
                const dayString = ["SUN", "MON", "TUE", "WED", "THU", "FRI", "SAT"][day]; // Get the day string (e.g., "MON")
                const hasTimes = (schedule[dayString] || []).length > 0; // Check if there are available times for that day
                return hasTimes ? [true, ""] : [false, ""]; // Allow if times exist, otherwise disable
            };
        }

        function formSubmission(event, response, form) {
            if (debugLogging) {
                console.log('Form submitted successfully!');
            }

            if(hasValidValue(response, fields.name) && hasValidValue(response, fields.email)){
                if (hasValidValue(response, fields.time)) {
                    sendEmail(response, true);
                }
                else{
                    sendEmail(response, false);
                }
            }
            else {
                if (debugLogging) {
                    console.log("Not enough data for a booking");
                }
            }
        }

        function hasValidValue(formData, key) {
            const value = key ? formData.get(key) : null;
            return typeof value === "string" && value.trim() !== "";
        }

        function sendEmail(formData, isBooking) {
            let url = 'https://api.dreamagility-coreservices.co.uk/api/bookingmanager/';

            const value = role => fields[role] ? formData.get(fields[role]) : '';
            let data = {
                CustomerName: value('name'),
                CustomerEmail: value('email'),
                CustomerRefCode: value('ref_code')
            };

            if (fields.phone && formData.has(fields.phone)) {
                data.CustomerPhone = value('phone');
            };

            if (isBooking) {
                data.EventName = formData.get(fields['class']);
                data.EventLength = events?.[data.EventName]?.["LENGTH"];
                data.BookingDate = value('date');
                data.BookingTime = value('time');
                data.BookingTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                data.BookingColour = events?.[data.EventName]?.["COLOUR"] ?? null;
                data.CurrentUrl = formData.get('current_url') || window.location.href;
                data.AdditionalFields = additionalFields(formData);

                if (!data.EventLength) return;
                url += `booking/${encodeURIComponent(da_tracking_pixel_license)}`;
            }
            else{
                data.CustomerMessage = value('message');
                data.CustomerPhone = value('phone');

                url += `enquiry/${encodeURIComponent(da_tracking_pixel_license)}`;
            }
            data = JSON.stringify(data)

            fetch(url, {
                method: 'POST',
                body: data,
                headers: { 'Content-Type': 'application/json' },
                keepalive: true // Ensures request continues after navigation
            }).catch(() => {
                if (debugLogging) console.log('Dream Agility booking/enquiry request failed');
            });
        }

        function additionalFields(formData) {
            // Preserve the snippets' extra fields, including message and V2 location.
            const selected = new Set(['name', 'email', 'ref_code', 'phone', 'class', 'time', 'date'].map(role => fields[role]));
            const additional = Object.create(null);
            for (const [key, value] of formData.entries()) {
                if (/.*-\d+$/.test(key) && !selected.has(key)) additional[key] = String(value);
            }
            return additional;
        }

        function initializeV2() {
            const api = 'https://api.dreamagility-coreservices.co.uk/api/booking-manager-v2/public';
            const locationField = controls.location || $();
            const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;
            let selectedLocationId;
            let locationVersion = 0;
            let timeVersion = 0;
            let eventOptions = new Map();
            // Keep schedule metadata with the submitted selections, even if the visitor changes
            // the controls while Forminator is submitting. Nothing is persisted or shared.
            const schedules = new Map();

            function toggle(field, enabled) {
                field.prop('disabled', !enabled);
                field.closest('.forminator-field-select').toggleClass('disabled-field', !enabled);
            }

            function reset(field, placeholder) {
                field.empty().append(new Option(placeholder, ''));
                toggle(field, false);
            }

            function debug(message) {
                if (debugLogging) console.log('Dream Agility booking: ' + message);
            }

            async function request(path, body, method = 'GET', keepalive = false) {
                const options = {
                    method,
                    headers: { Authorization: `DA-License-Key ${da_tracking_pixel_license}` }
                };
                if (body !== undefined) {
                    options.body = JSON.stringify(body);
                    options.headers['Content-Type'] = 'application/json';
                }
                if (keepalive) options.keepalive = true;
                const response = await fetch(api + path, options);
                if (!response.ok) throw new Error('Booking service request failed');
                return response;
            }

            function parseDate(value) {
                const match = /^(\d{1,2})\/(\d{1,2})\/(\d{4})$/.exec(value || '');
                if (!match) return null;
                const [, month, day, year] = match.map(Number);
                const date = new Date(Date.UTC(year, month - 1, day));
                return date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day ? date : null;
            }

            function scheduleKey(location, event, date, time) {
                return JSON.stringify([location || '', event, date, time]);
            }

            async function loadEvents(location) {
                const version = ++locationVersion;
                ++timeVersion;
                selectedLocationId = location;
                eventOptions = new Map();
                reset(eventTypeField, 'Select an event');
                reset(timeField, 'Select a time');
                if (!location) return;
                try {
                    const response = await request(`/locations/${encodeURIComponent(location)}/events`);
                    const items = await response.json();
                    if (version !== locationVersion || !form.isConnected) return;
                    if (!Array.isArray(items)) throw new Error('Invalid events response');
                    items.forEach(item => {
                        if (item.eventId == null || typeof item.eventName !== 'string') return;
                        const value = item.eventId + '-' + item.eventName;
                        eventOptions.set(value, item);
                        eventTypeField.append(new Option(item.eventName, value));
                    });
                    toggle(eventTypeField, true);
                } catch (error) {
                    if (version !== locationVersion) return;
                    reset(eventTypeField, 'Events unavailable — select the location again');
                    debug('Events could not be loaded.');
                }
            }

            async function loadTimes() {
                const version = ++timeVersion;
                reset(timeField, 'Select a time');
                const eventValue = eventTypeField.val();
                const event = eventOptions.get(eventValue);
                const dateValue = dateField.val();
                const date = parseDate(dateValue);
                const locationValue = locationField.length ? locationField.val() : '';
                if (!event || !date) return;
                try {
                    const response = await request('/availability', {
                        EventId: event.eventId,
                        BookingDate: date,
                        UserTimeZone: timezone
                    }, 'POST');
                    const items = await response.json();
                    if (version !== timeVersion || !form.isConnected) return;
                    if (!Array.isArray(items)) throw new Error('Invalid availability response');
                    items.forEach(item => {
                        if (item.id == null || typeof item.startTime !== 'string') return;
                        const value = item.startTime + '|' + item.id;
                        schedules.set(scheduleKey(locationValue, eventValue, dateValue, value), { ...item });
                        timeField.append(new Option(item.startTime, value));
                    });
                    toggle(timeField, true);
                } catch (error) {
                    if (version !== timeVersion) return;
                    reset(timeField, 'Times unavailable — select the date again');
                    debug('Availability could not be loaded.');
                }
            }

            function eventChanged() {
                const event = eventOptions.get(eventTypeField.val());
                if (event) {
                    request(`/availability/refresh?eventId=${encodeURIComponent(event.eventId)}&locationId=${encodeURIComponent(selectedLocationId)}`, undefined, 'POST')
                        .catch(() => debug('Availability refresh failed.'));
                }
                loadTimes();
            }

            function submitBooking(event, formData) {
                if (!formData || typeof formData.get !== 'function') return;
                if (!['name', 'email', 'class', 'date', 'time'].every(role => hasValidValue(formData, fields[role]))) return;
                const value = role => fields[role] ? formData.get(fields[role]) : '';
                const schedule = schedules.get(scheduleKey(value('location'), value('class'), value('date'), value('time')));
                const date = parseDate(value('date'));
                if (!schedule || !date) return;
                const data = {
                    CustomerName: value('name'),
                    CustomerEmail: value('email'),
                    CustomerRefCode: value('ref_code'),
                    BookingDate: date,
                    EventSlotId: schedule.eventSlotId,
                    EventScheduleId: schedule.eventScheduleId,
                    StaffId: schedule.staffId,
                    UserTimeZone: timezone,
                    AdditionalFields: additionalFields(formData)
                };
                if (fields.phone && formData.has(fields.phone)) data.CustomerPhone = value('phone');
                request('/bookings', data, 'POST', true).catch(() => debug('Booking request failed.'));
            }

            reset(eventTypeField, 'Select an event');
            reset(timeField, 'Select a time');
            reset(locationField, 'Select a location');
            (async function () {
                try {
                    const licenseConfig = await (await request('/licenses/config')).json();
                    if (licenseConfig.bookingManager !== true || !form.isConnected) {
                        debug('Booking is not enabled for this license.');
                        return;
                    }
                    const locations = await (await request('/locations')).json();
                    if (!Array.isArray(locations) || !form.isConnected) return;
                    if (licenseConfig.ssaMultiLocation === true) {
                        if (!locationField.length) {
                            console.warn('Dream Agility booking: SSA V2 multi-location forms need da-booking-location on a location dropdown.');
                            return;
                        }
                        locations.forEach(location => locationField.append(new Option(location.name, location.locationId)));
                        toggle(locationField, true);
                        locationField.on('change', () => loadEvents(locationField.val()));
                    } else if (locations.length === 1) {
                        if (locationField.length) {
                            locationField.append(new Option(locations[0].name, locations[0].locationId)).val(String(locations[0].locationId));
                            toggle(locationField, true);
                            locationField.on('change', () => loadEvents(locationField.val()));
                        }
                        await loadEvents(locations[0].locationId);
                    } else {
                        debug('The license needs exactly one location or multi-location enabled.');
                        return;
                    }
                    eventTypeField.on('change', eventChanged);
                    dateField.on('change', loadTimes);
                    $(form).on('forminator:form:submit:success', submitBooking);
                } catch (error) {
                    debug('Booking configuration could not be loaded.');
                }
            })();
        }

        async function checkAvailability(timesToCheck, eventLength) {
            let url = `https://api.dreamagility-coreservices.co.uk/api/bookingmanager/is_available/${encodeURIComponent(da_tracking_pixel_license)}`;

            let payload = {
                EventName: eventTypeField.val(),
                BookingDate: dateField.val(),
                BookingTimes: timesToCheck,
                BookingTimezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
                BookingLength: eventLength,
            }

            payload = JSON.stringify(payload)


            const response = await fetch(
                url, {
                    method: 'POST',
                    body: payload,
                    headers: { 'Content-Type': 'application/json' },
                }
            );

            if (!response.ok) {
                throw new Error('Network response was not ok');
            }

            const data = await response.json();
            if (!Array.isArray(data.available)) throw new Error('Invalid availability response');
            return data.available;
        }

        if (new URLSearchParams(window.location.search).get('da-debug-logging') === 'true') {
            debugLogging = true;
        }

        // Resolve the license the same way the tracking pixel does: an exact hostname match in the
        // license map, then the first "*" wildcard whose suffix matches, otherwise the single license.
        if (config.licenseMap && !config.license) {
            let licenseMap;
            try {
                licenseMap = JSON.parse(config.licenseMap);
            } catch (error) {
                licenseMap = {};
            }
            licenseMap = licenseMap && typeof licenseMap === 'object' ? licenseMap : {};

            const hostname = window.location.hostname;
            const wildcard = Object.keys(licenseMap).find(key => key.startsWith('*') && hostname.endsWith(key.substring(1)));
            da_tracking_pixel_license = licenseMap[hostname] || (wildcard ? licenseMap[wildcard] : undefined);
        } else if (config.license) {
            da_tracking_pixel_license = config.license;
        }

        if (!da_tracking_pixel_license) {
            if (debugLogging) console.log('No Dream Agility booking license detected');
            return true;
        }

        function listenForSubmission() {
            $(form).on('forminator:form:submit:success', function (event, response) {
                if (response && typeof response.get === 'function') formSubmission(event, response, form);
            });
        }

        if (setup.mode === 'enquiry') {
            listenForSubmission();
            return true;
        }
        if (config.version === 'v2') {
            initializeV2();
            return true;
        }
        timetableURL = `https://client-timetables.s3.eu-west-1.amazonaws.com/timetable-${encodeURIComponent(da_tracking_pixel_license)}.csv`;
        timeField.empty().append(new Option('Select Time', '')).prop('disabled', true);
        fetchTimetable().then(function (result) {
            if (!result || !form.isConnected) return;
            eventTypeField.on('change', filterTime);
            eventTypeField.on('change', setAvailableDates);
            dateField.on('change', filterTime);
            listenForSubmission();
        });
        return true;
    }

    function initializeForms() {
        $('form').each(function () {
            const match = (this.id || '').match(/^forminator-module-(\d+)(?:$|[^0-9])/);
            const id = this.getAttribute('data-form-id') || (match && match[1]);
            const setup = config.forms && config.forms[id];
            if (!setup || initialized.has(this)) return;
            if (initializeForm(this, setup)) initialized.add(this);
        });
    }
    initializeForms();
    // Forminator may render forms with AJAX after document ready.
    const observer = new MutationObserver(initializeForms);
    observer.observe(document.body, { childList: true, subtree: true });
});
