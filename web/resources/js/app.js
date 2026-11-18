import './bootstrap';
import L from 'leaflet';

const MELAKA = [2.25, 102.25];
const BRAND = { navy: '#13294b', amber: '#f2b705' };

function tiles(map) {
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);
}

function pin(latlng) {
    return L.circleMarker(latlng, {
        radius: 10, color: BRAND.navy, weight: 3, fillColor: BRAND.amber, fillOpacity: 1,
    });
}

/* Report form: click the map, use the phone's location, or type coordinates. All three stay in sync. */
function initReportMap() {
    const el = document.getElementById('report-map');
    if (!el) return;

    const lat = document.getElementById('latitude');
    const lng = document.getElementById('longitude');
    const status = document.getElementById('location-status');
    const map = L.map(el, { scrollWheelZoom: false }).setView(MELAKA, 11);
    tiles(map);
    let marker = null;

    const place = (latlng, pan = true) => {
        if (marker) marker.setLatLng(latlng);
        else marker = pin(latlng).addTo(map);
        if (pan) map.setView(latlng, Math.max(map.getZoom(), 15));
    };
    const write = (latlng) => {
        lat.value = latlng.lat.toFixed(7);
        lng.value = latlng.lng.toFixed(7);
    };

    if (lat.value && lng.value) place([+lat.value, +lng.value]);

    map.on('click', (e) => {
        place(e.latlng, false);
        write(e.latlng);
        status.textContent = 'Location pinned on the map.';
    });

    [lat, lng].forEach((input) => input.addEventListener('change', () => {
        const a = parseFloat(lat.value);
        const b = parseFloat(lng.value);
        if (Number.isFinite(a) && Number.isFinite(b)) place([a, b]);
    }));

    // Suggested places (e.g. accident hotspots on the patrol form) fill the pin and the road name.
    document.querySelectorAll('[data-spot]').forEach((button) => button.addEventListener('click', () => {
        const latlng = L.latLng(parseFloat(button.dataset.lat), parseFloat(button.dataset.lng));
        place(latlng);
        write(latlng);
        const road = document.getElementById('road');
        if (road) road.value = button.dataset.label;
        status.textContent = `Location set to ${button.dataset.label}.`;
    }));

    document.getElementById('use-location')?.addEventListener('click', (e) => {
        const button = e.currentTarget;
        if (!navigator.geolocation) {
            status.textContent = 'This browser cannot share its location. Tap the map instead.';
            return;
        }
        button.disabled = true;
        status.textContent = 'Finding your location...';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const latlng = L.latLng(pos.coords.latitude, pos.coords.longitude);
                place(latlng);
                write(latlng);
                status.textContent = 'Location found. Drag the map or tap to adjust.';
                button.disabled = false;
            },
            () => {
                status.textContent = 'Location was not shared. Tap the map or type the coordinates instead.';
                button.disabled = false;
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    });
}

/* Read-only map showing one point, e.g. on a report's detail page. */
function initPointMaps() {
    document.querySelectorAll('[data-point-map]').forEach((el) => {
        const latlng = [parseFloat(el.dataset.lat), parseFloat(el.dataset.lng)];
        const map = L.map(el, { scrollWheelZoom: false }).setView(latlng, 15);
        tiles(map);
        pin(latlng).addTo(map);
    });
}

/* Native <dialog>: Escape closes it, focus returns to the button that opened it. */
function initDialogs() {
    document.querySelectorAll('[data-dialog-open]').forEach((button) => {
        const dialog = document.getElementById(button.dataset.dialogOpen);
        if (!dialog) return;
        button.addEventListener('click', () => dialog.showModal());
        dialog.addEventListener('close', () => button.focus());
    });
    document.querySelectorAll('[data-dialog-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });
    // A dialog whose form failed validation reopens so the errors are visible next to the fields.
    document.querySelector('dialog[data-autoshow]')?.showModal();
}

/* Disable a form's submit button while it posts, so it cannot be sent twice. */
function initSubmitting() {
    document.querySelectorAll('form[data-submitting]').forEach((form) => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('[type="submit"]');
            if (!button) return;
            button.disabled = true;
            button.dataset.label = button.textContent;
            button.querySelector('[data-label]')?.replaceChildren(form.dataset.submitting);
        });
    });
}

/* Patrol crew: the team leader cannot also be ticked as an "other officer". */
function initCrewLeader() {
    const leader = document.getElementById('leader');
    if (!leader) return;
    const sync = () => document.querySelectorAll('input[name="crew[]"]').forEach((box) => {
        const isLeader = box.value === leader.value;
        box.disabled = isLeader;
        if (isLeader) box.checked = false;
        box.closest('label')?.classList.toggle('opacity-50', isLeader);
    });
    leader.addEventListener('change', sync);
    sync();
}

/* "Use my current location" for plain latitude/longitude fields, e.g. a hazard found on site. */
function initGeolocateButtons() {
    document.querySelectorAll('[data-geolocate]').forEach((button) => {
        const lat = document.getElementById(button.dataset.latInput);
        const lng = document.getElementById(button.dataset.lngInput);
        const status = document.getElementById(button.dataset.status);
        button.addEventListener('click', () => {
            if (!navigator.geolocation) {
                status.textContent = 'This browser cannot share its location. Type the coordinates instead.';
                return;
            }
            button.disabled = true;
            status.textContent = 'Finding your location...';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    lat.value = pos.coords.latitude.toFixed(7);
                    lng.value = pos.coords.longitude.toFixed(7);
                    status.textContent = 'Location filled in from this device.';
                    button.disabled = false;
                },
                () => {
                    status.textContent = 'Location was not shared. Type the coordinates instead.';
                    button.disabled = false;
                },
                { enableHighAccuracy: true, timeout: 10000 },
            );
        });
    });
}

/* A select whose options carry data-location fills a text field, unless the user typed their own. */
function initFillFromSelect() {
    document.querySelectorAll('select[data-fills]').forEach((select) => {
        const target = document.getElementById(select.dataset.fills);
        let lastFilled = '';
        const fill = () => {
            const value = select.selectedOptions[0]?.dataset.location ?? '';
            if (target.value === '' || target.value === lastFilled) {
                target.value = value;
                lastFilled = value;
            }
        };
        select.addEventListener('change', fill);
        fill();
    });
}

/* Mobile navigation toggle. */
function initNavToggle() {
    document.querySelectorAll('[data-nav-toggle]').forEach((button) => {
        const target = document.getElementById(button.getAttribute('aria-controls'));
        button.addEventListener('click', () => {
            const open = button.getAttribute('aria-expanded') === 'true';
            button.setAttribute('aria-expanded', String(!open));
            target.classList.toggle('hidden', open);
        });
    });
}

initReportMap();
initPointMaps();
initDialogs();
initSubmitting();
initCrewLeader();
initGeolocateButtons();
initFillFromSelect();
initNavToggle();
