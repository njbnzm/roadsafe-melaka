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

/*
 * Tap-to-pin map writing to two hidden inputs, e.g. a hazard's spot inside a dialog.
 * A map in a closed dialog has no size, so it is built the first time it becomes visible.
 */
function initPickMaps() {
    document.querySelectorAll('[data-pick-map]').forEach((el) => {
        const lat = document.getElementById(el.dataset.latInput);
        const lng = document.getElementById(el.dataset.lngInput);
        const status = document.getElementById(el.dataset.status);
        let map = null;
        let marker = null;

        const place = (latlng, pan = true) => {
            if (marker) marker.setLatLng(latlng);
            else marker = pin(latlng).addTo(map);
            if (pan) map.setView(latlng, Math.max(map.getZoom(), 16));
        };
        const build = () => {
            const start = lat.value && lng.value ? [+lat.value, +lng.value] : null;
            map = L.map(el, { scrollWheelZoom: false }).setView(start || MELAKA, start ? 16 : 11);
            tiles(map);
            if (start) place(start);
            map.on('click', (e) => {
                place(e.latlng, false);
                lat.value = e.latlng.lat.toFixed(7);
                lng.value = e.latlng.lng.toFixed(7);
                if (status) status.textContent = 'Hazard pinned on the map.';
            });
            lat.addEventListener('change', () => {
                if (lat.value && lng.value) place([+lat.value, +lng.value]);
            });
        };

        new ResizeObserver(() => {
            if (!el.offsetWidth) return;
            if (!map) build();
            else map.invalidateSize();
        }).observe(el);
    });
}

/* Hotspot map: AI risk zones as circles; on the staff map, accidents, hazards and patrols as switchable layers. */
const RISK_COLOURS = { Critical: '#b3261e', High: '#c2410c', Medium: '#dca604', Low: '#15803d' };

function popup(item) {
    const box = document.createElement('div');
    const title = document.createElement('strong');
    title.textContent = item.title;
    const detail = document.createElement('div');
    detail.textContent = item.detail;
    box.append(title, detail);
    return box;
}

function initHotspotMap() {
    const el = document.querySelector('[data-hotspot-map]');
    const source = document.getElementById('hotspot-data');
    if (!el || !source) return;

    const data = JSON.parse(source.textContent);
    const map = L.map(el, { scrollWheelZoom: false }).setView(MELAKA, 11);
    tiles(map);

    // Each zone: its real extent as a circle, plus a numbered marker matching its rank in the list,
    // so the zone stays visible at state-wide zoom and the map reads without relying on colour.
    const zones = L.layerGroup(data.zones.flatMap((z, i) => {
        const colour = RISK_COLOURS[z.level];
        const ink = z.level === 'Medium' ? '#0f172a' : '#fff'; // white on amber is too faint to read
        const area = L.circle([z.lat, z.lng], {
            radius: Math.max(z.radius, 200), color: colour, weight: 2, fillColor: colour, fillOpacity: 0.2,
        });
        const badge = L.marker([z.lat, z.lng], {
            title: `#${i + 1} ${z.title}`,
            icon: L.divIcon({
                className: '',
                html: `<span style="display:grid;place-items:center;width:30px;height:30px;border-radius:50%;background:${colour};`
                    + `color:${ink};font:700 14px Lexend,sans-serif;border:3px solid #fff;box-shadow:0 1px 3px rgba(15,23,42,.4)">`
                    + `${i + 1}</span>`,
                iconSize: [30, 30],
            }),
        }).bindPopup(popup(z));
        return [area, badge];
    })).addTo(map);

    if ('layers' in el.dataset) {
        const accidents = L.layerGroup((data.accidents ?? []).map((a) => L.circleMarker([a.lat, a.lng], {
            radius: 5, color: '#ffffff', weight: 1.5, fillColor: BRAND.navy, fillOpacity: 1,
        }).bindPopup(popup(a)))).addTo(map);

        const diamond = L.divIcon({
            className: '',
            html: '<span style="display:block;width:14px;height:14px;transform:rotate(45deg);background:#c2410c;border:2px solid #fff;outline:1px solid #c2410c"></span>',
            iconSize: [14, 14],
        });
        const hazards = L.layerGroup((data.hazards ?? []).map((h) => L.marker([h.lat, h.lng], { icon: diamond, title: h.title })
            .bindPopup(popup(h)))).addTo(map);

        const square = L.divIcon({
            className: '',
            html: '<span style="display:block;width:16px;height:16px;border-radius:3px;background:#f2b705;border:2px solid #13294b"></span>',
            iconSize: [16, 16],
        });
        const patrols = L.layerGroup((data.patrols ?? []).map((p) => L.marker([p.lat, p.lng], { icon: square, title: p.title })
            .bindPopup(popup(p)))).addTo(map);

        L.control.layers(null, {
            'AI risk zones': zones, 'Accidents, last 12 months': accidents, 'Open hazards': hazards, 'Planned patrols': patrols,
        }, { collapsed: window.innerWidth < 640 }).addTo(map); // folded on phones so it does not cover the map
    }

    const points = data.zones.map((z) => [z.lat, z.lng]);
    if (points.length > 1) map.fitBounds(points, { padding: [40, 40], maxZoom: 13 });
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
                status.textContent = 'This browser cannot share its location. Tap the map instead.';
                return;
            }
            button.disabled = true;
            status.textContent = 'Finding your location...';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    lat.value = pos.coords.latitude.toFixed(7);
                    lng.value = pos.coords.longitude.toFixed(7);
                    lat.dispatchEvent(new Event('change'));
                    status.textContent = 'Location filled in from this device.';
                    button.disabled = false;
                },
                () => {
                    status.textContent = 'Location was not shared. Tap the map instead.';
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

/* User form: staff details only apply to police, inspectors and IT officers, not public accounts. */
function initRoleFields() {
    const select = document.querySelector('[data-role-select]');
    const staff = document.querySelector('[data-staff-fields]');
    if (!select || !staff) return;
    const sync = () => { staff.hidden = select.value === 'ROL0001'; };
    select.addEventListener('change', sync);
    sync();
}

/* Show/hide password buttons. */
function initPasswordToggles() {
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        const input = document.getElementById(button.dataset.togglePassword);
        button.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.textContent = show ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', String(show));
        });
    });
}

/*
 * Password strength: one point each for length (8+), mixed case, a number and a symbol,
 * with a bonus for 12+ characters. It guides the person while they type; the server still
 * enforces the minimum (8 characters, mixed case, a number).
 */
function initStrengthMeters() {
    const levels = [
        { label: 'Too weak', colour: '#b3261e' },
        { label: 'Weak', colour: '#c2410c' },
        { label: 'Fair', colour: '#dca604' },
        { label: 'Good', colour: '#15803d' },
        { label: 'Strong', colour: '#15803d' },
    ];
    document.querySelectorAll('[data-strength-input]').forEach((input) => {
        const meter = document.getElementById(input.dataset.strengthInput);
        const bars = meter.querySelectorAll('[data-strength-bar]');
        const label = meter.querySelector('[data-strength-label]');
        const update = () => {
            const v = input.value;
            meter.hidden = v.length === 0;
            const checks = {
                length: v.length >= 8,
                case: /[a-z]/.test(v) && /[A-Z]/.test(v),
                number: /\d/.test(v),
                symbol: /[^A-Za-z0-9]/.test(v),
            };
            let score = Object.values(checks).filter(Boolean).length;
            if (!checks.length) score = Math.min(score, 1);
            if (v.length >= 12 && score >= 3) score = 4;
            const level = levels[score];
            bars.forEach((bar, i) => { bar.style.background = i < score ? level.colour : ''; });
            label.textContent = level.label;
            label.style.color = level.colour;
        };
        input.addEventListener('input', update);
        update();
    });
}

/* IC number: digits only, dashes added as the person types (900101-04-5123). */
function initIcInputs() {
    document.querySelectorAll('[data-ic-input]').forEach((input) => {
        input.addEventListener('input', () => {
            const d = input.value.replace(/\D/g, '').slice(0, 12);
            input.value = [d.slice(0, 6), d.slice(6, 8), d.slice(8, 12)].filter(Boolean).join('-');
        });
    });
}

/* Mobile number: digits only, one dash after the prefix as the person types (012-3456789). */
function initPhoneInputs() {
    document.querySelectorAll('[data-phone-input]').forEach((input) => {
        input.addEventListener('input', () => {
            const d = input.value.replace(/\D/g, '').slice(0, 11);
            input.value = d.length > 3 ? `${d.slice(0, 3)}-${d.slice(3)}` : d;
        });
    });
}

/* Sign in / Create account switch: swaps the forms in place and keeps the address in step. */
function initAuthSwitch() {
    const box = document.querySelector('[data-auth]');
    if (!box) return;
    const show = (key) => {
        box.querySelectorAll('[data-auth-tab]').forEach((tab) => {
            if (tab.dataset.authTab === key) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        });
        box.querySelectorAll('[data-auth-panel]').forEach((p) => { p.hidden = p.dataset.authPanel !== key; });
        box.querySelectorAll('[data-auth-intro]').forEach((p) => { p.hidden = p.dataset.authIntro !== key; });
        document.title = `${key === 'login' ? 'Sign in' : 'Create account'} · RoadSafe Melaka`;
    };
    box.querySelectorAll('[data-auth-tab]').forEach((tab) => tab.addEventListener('click', (e) => {
        e.preventDefault();
        show(tab.dataset.authTab);
        history.replaceState(null, '', tab.href);
        box.querySelector(`[data-auth-panel="${tab.dataset.authTab}"] input:not([type=hidden])`)?.focus();
    }));
}

/* Audit table: compact rows, remembered on this device. */
function initCompactToggles() {
    document.querySelectorAll('[data-compact-toggle]').forEach((button) => {
        const table = document.getElementById(button.dataset.compactToggle);
        if (!table) return;
        const set = (on) => {
            table.classList.toggle('is-compact', on);
            button.setAttribute('aria-pressed', String(on));
        };
        try { set(localStorage.getItem('rs-compact') === '1'); } catch { /* storage blocked: default view */ }
        button.addEventListener('click', () => {
            const on = button.getAttribute('aria-pressed') !== 'true';
            set(on);
            try { localStorage.setItem('rs-compact', on ? '1' : '0'); } catch { /* not remembered */ }
        });
    });
}

/* Mobile navigation toggle. */
function initAutoSubmit() {
  document.querySelectorAll('select[data-autosubmit]').forEach((select) => {
    select.addEventListener('change', () => select.form.requestSubmit());
  });
}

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
initHotspotMap();
initDialogs();
initSubmitting();
initCrewLeader();
initGeolocateButtons();
initFillFromSelect();
initRoleFields();
initPasswordToggles();
initStrengthMeters();
initIcInputs();
initPhoneInputs();
initAuthSwitch();
initCompactToggles();
initNavToggle();
initPickMaps();
initAutoSubmit();
