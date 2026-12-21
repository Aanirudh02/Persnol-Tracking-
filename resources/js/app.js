import Chart from 'chart.js/auto';
import './keep-place.js';
import './expense-form.js';
import './income-form.js';
import './food-form.js';
import './bulk-entry.js';
import './row-actions.js';
import './bulk-actions.js';
import './category-strip.js';
import './filter-box.js';
import './report-form.js';
import './todos.js';
import './limits.js';
import './calendar.js';
import './recurring.js';
import './permissions.js';
import './access.js';

window.Chart = Chart;

// Global Toast System
window.showToast = function (message, type = 'success') {
    const container = document.getElementById('toast-container');
    if (!container) return;

    const toast = document.createElement('div');
    const colors = {
        success: 'bg-emerald-600 text-white shadow-emerald-500/20',
        error: 'bg-rose-600 text-white shadow-rose-500/20',
        info: 'bg-indigo-600 text-white shadow-indigo-500/20',
        warning: 'bg-amber-600 text-white shadow-amber-500/20',
    };

    toast.className = `flex items-center gap-3 px-4 py-3 rounded-xl shadow-lg text-sm font-medium transition-all duration-300 transform translate-y-2 opacity-0 ${colors[type] || colors.info}`;
    const text = document.createElement('span');
    text.textContent = message;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'ml-auto opacity-75 hover:opacity-100';
    close.setAttribute('aria-label', 'Dismiss notification');
    close.textContent = '×';
    close.addEventListener('click', () => toast.remove());
    toast.append(text, close);

    container.appendChild(toast);
    requestAnimationFrame(() => {
        toast.classList.remove('translate-y-2', 'opacity-0');
    });

    setTimeout(() => {
        toast.classList.add('opacity-0', 'translate-y-2');
        setTimeout(() => toast.remove(), 300);
    }, 4000);
};

// Geolocation helper
window.getCurrentCoordinates = function() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            reject(new Error('Geolocation is not supported by your browser'));
        } else {
            navigator.geolocation.getCurrentPosition(
                (pos) => resolve({
                    latitude: pos.coords.latitude,
                    longitude: pos.coords.longitude
                }),
                (err) => reject(err),
                { enableHighAccuracy: true, timeout: 10000, maximumAge: 0 }
            );
        }
    });
};

// Reverse geocoding helper (fallback display)
window.fetchAddressFromCoords = async function(lat, lon) {
    try {
        const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lon}`);
        if (!res.ok) return `${lat.toFixed(4)}, ${lon.toFixed(4)}`;
        const data = await res.json();
        return data.display_name || `${lat.toFixed(4)}, ${lon.toFixed(4)}`;
    } catch (e) {
        return `${lat.toFixed(4)}, ${lon.toFixed(4)}`;
    }
};

// Light theme only — keep helpers for compatibility but force light
window.initTheme = function() {
    document.documentElement.classList.remove('dark');
    localStorage.setItem('theme', 'light');
};
window.toggleTheme = function() {
    document.documentElement.classList.remove('dark');
    localStorage.setItem('theme', 'light');
};
window.initTheme();

// Keep inline modal implementations consistent across the legacy Blade views.
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;

    document.querySelectorAll('.fixed:not(.hidden)').forEach((element) => {
        if (element.id === 'toast-container') return;
        if (element.classList.contains('z-50')) element.classList.add('hidden');
    });
});

// Forms marked data-enter-next: Enter moves to the next field instead of submitting.
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' || event.isComposing) return;

    const field = event.target;
    const form = field.closest?.('form[data-enter-next]');
    if (!form || !field.matches('input, select')) return;

    event.preventDefault();

    const targets = [...form.querySelectorAll('input, select:not(.ss-native), button.ss-btn, textarea, [type="submit"]')].filter((element) => (
        element === field
        || (!element.disabled
            && !['hidden', 'checkbox', 'radio', 'file'].includes(element.type)
            && element.getClientRects().length > 0)
    ));
    targets[targets.indexOf(field) + 1]?.focus();
});

const syncModalScrollLock = () => {
    const hasOpenModal = [...document.querySelectorAll('.fixed.z-50')]
        .some((element) => !element.classList.contains('hidden'));
    document.body.classList.toggle('modal-open', hasOpenModal);
};

const modalObserver = new MutationObserver(syncModalScrollLock);
modalObserver.observe(document.documentElement, { attributes: true, subtree: true, attributeFilter: ['class'] });
document.addEventListener('DOMContentLoaded', syncModalScrollLock);

function debounce(fn, ms) {
    let t;
    return (...args) => {
        clearTimeout(t);
        t = setTimeout(() => fn(...args), ms);
    };
}

// The server answers 503 when the free map servers are silent: not the same as "no matches"
const MAPS_DOWN = '<div class="px-3 py-2 text-xs text-rose-600">The map search is not answering. Try again in a moment.</div>';

window.bindPlaceAutocomplete = function(inputId, suggestId, hiddenIds, onPick) {
    const input = document.getElementById(inputId);
    const box = document.getElementById(suggestId);
    if (!input || !box) return;
    let latestResults = [];

    const applyPlace = (label, lat, lng) => {
        input.value = label;
        if (hiddenIds.lat) document.getElementById(hiddenIds.lat).value = lat;
        if (hiddenIds.lng) document.getElementById(hiddenIds.lng).value = lng;
        if (hiddenIds.address) document.getElementById(hiddenIds.address).value = label;
        if (hiddenIds.picked) {
            const picked = document.getElementById(hiddenIds.picked);
            if (picked) {
                picked.textContent = 'Selected: ' + label;
                picked.classList.remove('hidden');
            }
        }
        if (hiddenIds.maps) {
            const maps = document.getElementById(hiddenIds.maps);
            if (maps) {
                maps.href = `https://www.google.com/maps/search/?api=1&query=${lat},${lng}`;
                maps.classList.remove('hidden');
            }
        }
        box.classList.add('hidden');
        if (typeof onPick === 'function') onPick();
    };

    const run = debounce(async () => {
        const q = input.value.trim();
        if (q.length < 3) {
            box.classList.add('hidden');
            box.innerHTML = '';
            return;
        }
        try {
            const res = await fetch(`/geo/search?q=${encodeURIComponent(q)}`);
            if (res.status === 503) {
                box.innerHTML = MAPS_DOWN;
                box.classList.remove('hidden');
                return;
            }
            const data = await res.json();
            if (!Array.isArray(data) || !data.length) {
                box.innerHTML = '<div class="px-3 py-2 text-xs text-slate-400">No matches — try a shorter place name</div>';
                box.classList.remove('hidden');
                return;
            }
            latestResults = data;
            box.innerHTML = '';
            data.forEach((place) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.lat = place.lat;
                button.dataset.lng = place.lng;
                button.dataset.label = place.label;
                button.textContent = place.label;
                box.appendChild(button);
            });
            box.classList.remove('hidden');
            box.querySelectorAll('button').forEach((btn) => {
                btn.addEventListener('click', () => applyPlace(btn.dataset.label, btn.dataset.lat, btn.dataset.lng));
            });
        } catch (e) {
            box.innerHTML = '<div class="px-3 py-2 text-xs text-rose-500">Search failed — check connection</div>';
            box.classList.remove('hidden');
        }
    }, 350);

    input.addEventListener('input', () => {
        latestResults = [];
        if (hiddenIds.lat) document.getElementById(hiddenIds.lat).value = '';
        if (hiddenIds.lng) document.getElementById(hiddenIds.lng).value = '';
        if (hiddenIds.picked) {
            const picked = document.getElementById(hiddenIds.picked);
            if (picked) picked.classList.add('hidden');
        }
        if (hiddenIds.maps) {
            const maps = document.getElementById(hiddenIds.maps);
            if (maps) maps.classList.add('hidden');
        }
        run();
    });

    input.addEventListener('keydown', async (event) => {
        if (event.key !== 'Enter') return;

        event.preventDefault();
        const q = input.value.trim();
        if (q.length < 3) return;

        try {
            const data = latestResults.length
                ? latestResults
                : await fetch(`/geo/search?q=${encodeURIComponent(q)}`).then((response) => response.json());
            if (!Array.isArray(data) || !data[0]) return;

            // Enter picks the best match only; submitting here saved half-filled trips
            applyPlace(data[0].label, data[0].lat, data[0].lng);
        } catch (e) {
            latestResults = [];
        }
    });

    document.addEventListener('click', (e) => {
        if (!box.contains(e.target) && e.target !== input) box.classList.add('hidden');
    });
};

// ─── Trip Map State ────────────────────────────────────────────────────────
let _tripMap = null;
let _tripMapLayer = null;
let _tripMapMarkers = [];

function _ensureTripMap() {
    const container = document.getElementById('trip-map-preview');
    if (!container) return false;
    if (_tripMap) return true;

    if (typeof window.L === 'undefined') return false;

    _tripMap = window.L.map(container, { zoomControl: true, attributionControl: true });
    window.L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 19,
    }).addTo(_tripMap);

    return true;
}

function _clearTripMapOverlay() {
    if (_tripMapLayer) { _tripMapLayer.remove(); _tripMapLayer = null; }
    _tripMapMarkers.forEach(m => m.remove());
    _tripMapMarkers = [];
}

function _makeMarker(lat, lng, color, label) {
    if (!_tripMap || typeof window.L === 'undefined') return;
    const icon = window.L.divIcon({
        html: `<div style="
            width:28px;height:28px;border-radius:50% 50% 50% 0;
            background:${color};transform:rotate(-45deg);
            border:2px solid white;box-shadow:0 2px 6px rgba(0,0,0,.3);">
        </div>`,
        iconSize: [28, 28],
        iconAnchor: [14, 28],
        className: '',
    });
    const marker = window.L.marker([lat, lng], { icon })
        .bindTooltip(label, { permanent: false, direction: 'top', offset: [0, -30] })
        .addTo(_tripMap);
    _tripMapMarkers.push(marker);
    return marker;
}

// ─── Collect stops from dynamic stop rows ──────────────────────────────────
window.getStopsFromUI = function() {
    const rows = document.querySelectorAll('.stop-row');
    const stops = [];
    rows.forEach(row => {
        const lat = row.querySelector('[data-stop-lat]')?.value;
        const lng = row.querySelector('[data-stop-lng]')?.value;
        const label = row.querySelector('[data-stop-label]')?.value;
        if (lat && lng) {
            stops.push({ lat: parseFloat(lat), lng: parseFloat(lng), label: label || 'Stop' });
        }
    });
    return stops;
};

// ─── Build hidden stops JSON for form submission ───────────────────────────
window.syncStopsInput = function() {
    const stops = window.getStopsFromUI();
    const hidden = document.getElementById('stops_json');
    if (hidden) hidden.value = JSON.stringify(stops);
};

// ─── Update the "Open in Google Maps" link with stops ─────────────────────
function _updateDirMapsLink(slat, slng, elat, elng, stops) {
    const dirMaps = document.getElementById('dir_maps');
    if (!dirMaps) return;
    let url = `https://www.google.com/maps/dir/?api=1&origin=${slat},${slng}&destination=${elat},${elng}&travelmode=driving`;
    if (stops.length) {
        url += '&waypoints=' + stops.map(s => `${s.lat},${s.lng}`).join('|');
    }
    dirMaps.href = url;
    dirMaps.classList.remove('hidden');
}

// ─── Resolve stops the user typed but never picked from suggestions ─────────
window.resolveUnpickedStops = async function() {
    const rows = document.querySelectorAll('.stop-row');
    for (const row of rows) {
        const latEl = row.querySelector('[data-stop-lat]');
        const text = row.querySelector('input[type="text"]')?.value?.trim() || '';
        if (latEl?.value || text.length < 3) continue;
        try {
            const data = await fetch(`/geo/search?q=${encodeURIComponent(text)}`).then((r) => r.json());
            if (Array.isArray(data) && data[0]) {
                row.querySelector('input[type="text"]').value = data[0].label;
                latEl.value = data[0].lat;
                row.querySelector('[data-stop-lng]').value = data[0].lng;
                row.querySelector('[data-stop-label]').value = data[0].label;
            }
        } catch (e) {}
    }
    window.syncStopsInput();
};

function _escapeAttr(value) {
    return String(value ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

let _tripPreviewToken = 0;

// ─── Main preview & map updater ────────────────────────────────────────────
window.previewTripRoute = async function(mileage = 40) {
    const requestToken = ++_tripPreviewToken;
    const slat = document.getElementById('start_latitude')?.value;
    const slng = document.getElementById('start_longitude')?.value;
    const elat = document.getElementById('end_latitude')?.value;
    const elng = document.getElementById('end_longitude')?.value;

    const preview = document.getElementById('route-preview');
    const mileageEl = document.getElementById('preview-mileage');
    const hint = document.getElementById('preview-hint');
    const dirMaps = document.getElementById('dir_maps');

    if (mileageEl) mileageEl.textContent = Number(mileage).toFixed(1);
    if (!preview) return;

    if (!slat || !slng || !elat || !elng) {
        document.getElementById('preview-one-way').textContent = '—';
        document.getElementById('preview-total').textContent = '—';
        document.getElementById('preview-litres').textContent = '—';
        const costEl = document.getElementById('preview-cost');
        if (costEl) costEl.textContent = '—';
        if (hint) hint.classList.remove('hidden');
        if (dirMaps) dirMaps.classList.add('hidden');
        return;
    }

    const stops = window.getStopsFromUI();
    window.syncStopsInput();

    const waypoints = [
        { lat: parseFloat(slat), lng: parseFloat(slng) },
        ...stops.map(s => ({ lat: s.lat, lng: s.lng })),
        { lat: parseFloat(elat), lng: parseFloat(elng) },
    ];

    // ── Distance calculation ──
    try {
        const res = await fetch(`/geo/route?waypoints=${encodeURIComponent(JSON.stringify(waypoints))}`);
        const data = await res.json();
        if (requestToken !== _tripPreviewToken) return; // a newer preview is already running
        const oneWay = data.distance_km;
        if (oneWay == null) throw new Error('No route distance');

        const toAndFro = document.querySelector('input[name="to_and_fro"]')?.checked;
        const total = toAndFro ? oneWay * 2 : oneWay;
        const litres = mileage > 0 ? (total / mileage) : 0;

        if (hint) hint.classList.add('hidden');
        document.getElementById('preview-one-way').textContent = oneWay.toFixed(2);
        document.getElementById('preview-total').textContent = total.toFixed(2);
        document.getElementById('preview-litres').textContent = litres.toFixed(3);
        // Cost from the chosen vehicle's latest fuel price (data-price on its option)
        const costEl = document.getElementById('preview-cost');
        if (costEl) {
            const price = parseFloat(document.getElementById('vehicle_id')?.selectedOptions?.[0]?.dataset?.price || '');
            costEl.textContent = price > 0 ? `₹${(litres * price).toFixed(2)}` : 'no fuel price yet';
        }
        _updateDirMapsLink(slat, slng, elat, elng, stops);
    } catch (e) {
        if (requestToken !== _tripPreviewToken) return;
        if (hint) {
            hint.textContent = 'Route distance unavailable right now — the trip will be saved with a straight-line estimate.';
            hint.classList.remove('hidden');
        }
    }

    // ── Map preview (Leaflet / OSM) ──
    if (requestToken !== _tripPreviewToken) return;
    if (!_ensureTripMap()) return;
    _clearTripMapOverlay();

    try {
        // Fetch OSRM route geometry
        const coords = waypoints.map(w => `${w.lng},${w.lat}`).join(';');
        const routeRes = await fetch(
            `https://router.project-osrm.org/route/v1/driving/${coords}?overview=full&geometries=geojson`,
            { headers: { 'User-Agent': 'LifeTracker/1.0' } }
        );
        const routeData = await routeRes.json();
        const geometry = routeData?.routes?.[0]?.geometry;

        if (geometry) {
            _tripMapLayer = window.L.geoJSON(geometry, {
                style: { color: '#3b82f6', weight: 4, opacity: 0.85 },
            }).addTo(_tripMap);
        }

        // Add markers
        _makeMarker(parseFloat(slat), parseFloat(slng), '#16a34a', 'Start');
        stops.forEach((s, i) => _makeMarker(s.lat, s.lng, '#f59e0b', `Stop ${i + 1}: ${s.label}`));
        _makeMarker(parseFloat(elat), parseFloat(elng), '#dc2626', 'End');

        // Fit map bounds
        const allPoints = waypoints.map(w => [w.lat, w.lng]);
        _tripMap.fitBounds(window.L.latLngBounds(allPoints).pad(0.15));
    } catch (e) {
        // Fallback: just centre on start/end midpoint
        const midLat = (parseFloat(slat) + parseFloat(elat)) / 2;
        const midLng = (parseFloat(slng) + parseFloat(elng)) / 2;
        _makeMarker(parseFloat(slat), parseFloat(slng), '#16a34a', 'Start');
        _makeMarker(parseFloat(elat), parseFloat(elng), '#dc2626', 'End');
        _tripMap.setView([midLat, midLng], 12);
    }
};

// ─── Stop row management ───────────────────────────────────────────────────
let _stopIndex = 0;

window.addStopRow = function(initialLabel = '', initialLat = '', initialLng = '') {
    const container = document.getElementById('stops-container');
    if (!container) return;

    const idx = _stopIndex++;
    const row = document.createElement('div');
    row.className = 'stop-row';
    row.dataset.stopIdx = idx;

    const suggestId = `stop_suggest_${idx}`;
    row.innerHTML = `
        <div class="stop-input-wrap">
            <label class="block font-semibold text-slate-700 mb-1 text-xs">📍 Via (stop ${container.children.length + 1})</label>
            <input
                type="text"
                class="w-full px-3 py-2.5 bg-slate-50 border border-amber-300 rounded-xl text-sm"
                autocomplete="off"
                placeholder="e.g. Gandhipuram Bus Stand, Coimbatore"
                value="${_escapeAttr(initialLabel)}"
            >
            <input type="hidden" data-stop-lat value="${_escapeAttr(initialLat)}">
            <input type="hidden" data-stop-lng value="${_escapeAttr(initialLng)}">
            <input type="hidden" data-stop-label value="${_escapeAttr(initialLabel)}">
            <div id="${suggestId}" class="geo-suggest hidden"></div>
        </div>
        <button type="button" class="remove-stop-btn" title="Remove stop" onclick="window.removeStopRow(this)">✕</button>
    `;

    container.appendChild(row);

    // Bind autocomplete on the new input
    const input = row.querySelector('input[type="text"]');
    const box = row.querySelector('.geo-suggest');
    const latEl = row.querySelector('[data-stop-lat]');
    const lngEl = row.querySelector('[data-stop-lng]');
    const labelEl = row.querySelector('[data-stop-label]');

    const applyStop = (label, lat, lng) => {
        input.value = label;
        latEl.value = lat;
        lngEl.value = lng;
        labelEl.value = label;
        box.classList.add('hidden');
        window.syncStopsInput();
        const getMileage = () => parseFloat(document.getElementById('vehicle_id')?.selectedOptions?.[0]?.dataset?.mileage || '40');
        window.previewTripRoute(getMileage());
    };

    const run = debounce(async () => {
        const q = input.value.trim();
        if (q.length < 3) { box.classList.add('hidden'); return; }
        try {
            const res = await fetch(`/geo/search?q=${encodeURIComponent(q)}`);
            if (res.status === 503) {
                box.innerHTML = MAPS_DOWN;
                box.classList.remove('hidden');
                return;
            }
            const data = await res.json();
            if (!Array.isArray(data) || !data.length) {
                box.innerHTML = '<div class="px-3 py-2 text-xs text-slate-400">No matches</div>';
                box.classList.remove('hidden');
                return;
            }
            box.innerHTML = '';
            data.forEach(place => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = place.label;
                btn.addEventListener('click', () => applyStop(place.label, place.lat, place.lng));
                box.appendChild(btn);
            });
            box.classList.remove('hidden');
        } catch (e) {}
    }, 350);

    input.addEventListener('input', () => {
        latEl.value = ''; lngEl.value = ''; labelEl.value = '';
        run();
    });
    input.addEventListener('keydown', async (e) => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const q = input.value.trim();
        if (q.length < 3) return;
        try {
            const res = await fetch(`/geo/search?q=${encodeURIComponent(q)}`);
            const data = await res.json();
            if (data?.[0]) applyStop(data[0].label, data[0].lat, data[0].lng);
        } catch (e) {}
    });
    document.addEventListener('click', (e) => {
        if (!box.contains(e.target) && e.target !== input) box.classList.add('hidden');
    });

    // Renumber existing stop labels
    _renumberStops();

    if (initialLat && initialLng) {
        const getMileage = () => parseFloat(document.getElementById('vehicle_id')?.selectedOptions?.[0]?.dataset?.mileage || '40');
        window.previewTripRoute(getMileage());
    }
};

window.removeStopRow = function(btn) {
    const row = btn.closest('.stop-row');
    if (row) row.remove();
    _renumberStops();
    window.syncStopsInput();
    const getMileage = () => parseFloat(document.getElementById('vehicle_id')?.selectedOptions?.[0]?.dataset?.mileage || '40');
    window.previewTripRoute(getMileage());
};

function _renumberStops() {
    const container = document.getElementById('stops-container');
    if (!container) return;
    [...container.querySelectorAll('.stop-row')].forEach((row, i) => {
        const lbl = row.querySelector('label');
        if (lbl) lbl.textContent = `📍 Via (stop ${i + 1})`;
    });
}

// Global Image Lightbox Modal Functions
window.openImageModal = window.openImageModal || function(url, title = 'Image Preview', subtitle = '') {
    let modal = document.getElementById('global-image-modal');
    if (!modal) {
        // Create fallback dialog on the fly if missing
        modal = document.createElement('div');
        modal.id = 'global-image-modal';
        modal.className = 'fixed inset-0 z-50 bg-black/80 backdrop-blur-md flex items-center justify-center p-3 sm:p-6';
        modal.onclick = (e) => { if (e.target === modal) window.closeImageModal(); };
        modal.innerHTML = `
            <div class="relative max-w-4xl w-full max-h-[92vh] bg-slate-900 border border-slate-700/60 rounded-3xl shadow-2xl flex flex-col overflow-hidden" onclick="event.stopPropagation()">
                <div class="px-5 py-3.5 border-b border-slate-800 flex items-center justify-between bg-slate-900/90">
                    <div class="min-w-0 pr-4">
                        <h4 id="global-image-modal-title" class="text-sm font-bold text-white truncate">${title}</h4>
                        <p id="global-image-modal-subtitle" class="text-xs text-slate-400 truncate">${subtitle}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a id="global-image-modal-external" href="${url}" target="_blank" class="p-2 rounded-xl bg-slate-800 text-slate-300 text-xs">Open Original</a>
                        <button type="button" onclick="window.closeImageModal()" class="p-2 rounded-xl bg-slate-800 text-slate-300 text-sm font-bold">&times;</button>
                    </div>
                </div>
                <div class="p-3 sm:p-5 bg-black/60 flex items-center justify-center overflow-auto max-h-[calc(92vh-75px)]">
                    <img id="global-image-modal-img" src="${url}" alt="Preview" class="max-w-full max-h-[75vh] object-contain rounded-xl shadow-lg border border-slate-800">
                </div>
            </div>`;
        document.body.appendChild(modal);
        document.body.classList.add('overflow-hidden');
        return;
    }

    const img = document.getElementById('global-image-modal-img');
    const titleEl = document.getElementById('global-image-modal-title');
    const subEl = document.getElementById('global-image-modal-subtitle');
    const extEl = document.getElementById('global-image-modal-external');

    if (img) img.src = url;
    if (extEl) extEl.href = url;
    if (titleEl) titleEl.textContent = title;
    if (subEl) subEl.textContent = subtitle;

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
};

window.closeImageModal = window.closeImageModal || function() {
    const modal = document.getElementById('global-image-modal');
    if (modal) {
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }
};

window.openPhotoModal = window.openImageModal;
window.closePhotoModal = window.closeImageModal;


// "Other" in any dropdown of a saving form opens an optional text box under it.
// What you type replaces "Other" (see ResolveOtherChoices); leave it empty to keep "Other".
(function () {
    let otherBoxCounter = 0;

    const isOtherOption = (option) => !!option && option.textContent.replace(/[^a-z]/gi, '').toLowerCase() === 'other';

    const isSavingForm = (form) => {
        if (!form) return false;
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        return method === 'POST';
    };

    const boxFor = (select) => {
        const next = select.nextElementSibling;
        return next && next.dataset.otherBoxFor === select.name ? next : null;
    };

    const buildBox = (select) => {
        const index = otherBoxCounter++;
        const isCategory = /(^|\[)category_id\]?$/.test(select.name);
        const box = document.createElement('div');
        box.dataset.otherBoxFor = select.name;
        box.className = 'mt-1.5 space-y-1';

        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = `_other[${index}][field]`;
        field.value = select.name;

        const text = document.createElement('input');
        text.type = 'text';
        text.name = `_other[${index}][value]`;
        text.maxLength = 100;
        text.placeholder = isCategory ? 'Type the category (optional)' : 'Type it (optional)';
        text.className = 'w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white';

        box.append(field, text);

        if (isCategory) {
            const hint = document.createElement('p');
            hint.className = 'text-[11px] text-slate-500';
            hint.textContent = 'A new category is added if it is not in the list yet.';
            box.append(hint);
        } else {
            const label = document.createElement('label');
            label.className = 'flex items-center gap-1.5 text-[11px] text-slate-600 dark:text-slate-400';
            const save = document.createElement('input');
            save.type = 'checkbox';
            save.name = `_other[${index}][save]`;
            save.value = '1';
            label.append(save, document.createTextNode('Add to list for next time'));
            box.append(label);
        }

        select.insertAdjacentElement('afterend', box);

        return box;
    };

    const syncOtherBox = (select) => {
        if (!(select instanceof HTMLSelectElement) || !select.name || select.multiple || select.name.startsWith('_other')) return;
        if (!isSavingForm(select.form)) return;

        // A disabled select is not sent (bulk add: a field of another row type), so neither is its box
        const showBox = !select.disabled && isOtherOption(select.options[select.selectedIndex]);
        let box = boxFor(select);

        if (showBox && !box) {
            box = buildBox(select);
        }
        if (!box) return;

        box.classList.toggle('hidden', !showBox);
        box.querySelectorAll('input').forEach((input) => { input.disabled = !showBox; });
    };

    document.addEventListener('change', (event) => syncOtherBox(event.target));
    window.syncOtherBox = syncOtherBox;

    // A saved value that is no longer in the list (typed earlier with "Other") is shown, not lost.
    const keepCurrentValue = (select) => {
        const current = select.dataset.current;
        if (!current || Array.from(select.options).some((option) => option.value === current)) return;
        select.add(new Option(current, current, true, true));
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('select[data-current]').forEach(keepCurrentValue);
        document.querySelectorAll('form select').forEach(syncOtherBox);
    });
})();


// Searchable dropdowns (UI redesign part 2): every <select> in a form becomes a searchable list.
// The real <select> stays underneath (visually hidden, still sent with the form, still the value
// other scripts read and set). Enter, ↓, Space or typing opens the list; typing filters; ↑↓ + Enter
// picks and moves to the next field; Esc closes. Opt out with data-native.
// Category lists (options with data-parent-id) are a tree: the arrow (or ← →) closes and opens one main
// category, "Close all" is at the bottom, and closed ones are remembered in this browser.
(function () {
    const SKIP = 'select[multiple], select[data-native]';
    const nativeValue = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
    const nativeIndex = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'selectedIndex');
    const touch = window.matchMedia?.('(pointer: coarse)').matches;
    let current = null;

    const CLOSED_KEY = 'category-tree-closed';
    const readClosed = () => {
        try { return new Set(JSON.parse(localStorage.getItem(CLOSED_KEY) || '[]')); } catch { return new Set(); }
    };
    const saveClosed = (closed) => {
        try { localStorage.setItem(CLOSED_KEY, JSON.stringify([...closed])); } catch { /* private window */ }
    };

    const isShown = (element) => element.getClientRects().length > 0;
    const textOf = (option) => (option.dataset.name || option.textContent).replace(/^[\s—–-]+/, '').trim();

    // The next (or previous) field of the form the keyboard should land on
    window.focusNextField = function (from, step = 1) {
        const form = from.closest('form');
        if (!form) return false;
        const fields = [...form.querySelectorAll('input, textarea, select, button.ss-btn, [data-nav], button[type="submit"]')].filter((element) => (
            element === from || (
                !element.disabled
                && !element.classList.contains('ss-native')
                && !['hidden', 'file'].includes(element.type)
                && element.tabIndex !== -1
                && isShown(element)
            )
        ));
        const next = fields[fields.indexOf(from) + step];
        if (!next) return false;
        next.focus();
        if (next.select && ['text', 'number', 'search', 'tel', 'email', ''].includes(next.type)) next.select();
        return true;
    };

    const close = (refocus = false) => {
        if (!current) return;
        const { button, pop } = current;
        pop.remove();
        current = null;
        button.setAttribute('aria-expanded', 'false');
        if (refocus) button.focus({ preventScroll: true });
    };

    const itemsOf = (select) => [...select.options]
        .filter((option) => !option.hidden)
        .map((option, index, all) => {
            const parentId = option.dataset.parentId;
            const parent = parentId ? [...select.options].find((item) => item.value === parentId) : null;
            return {
                option,
                label: textOf(option),
                group: option.parentElement?.tagName === 'OPTGROUP' ? option.parentElement.label : '',
                parent: parent ? textOf(parent) : '',
                parentKey: parent ? `${parent.value}:${textOf(parent)}` : '',
                key: `${option.value}:${textOf(option)}`,
                hasChildren: option.value !== '' && all.some((item) => item.dataset.parentId === option.value),
                disabled: option.disabled,
            };
        });

    const open = (select, button, typed = '') => {
        close();
        const items = itemsOf(select);
        const pop = document.createElement('div');
        pop.className = 'ss-pop';
        pop.setAttribute('role', 'listbox');
        const search = document.createElement('input');
        search.type = 'text';
        search.className = 'ss-search';
        search.placeholder = 'Type to search…';
        search.autocomplete = 'off';
        const list = document.createElement('div');
        list.className = 'ss-list';
        const foot = document.createElement('div');
        foot.className = 'ss-foot';
        foot.textContent = '↑↓ move · Enter pick · Esc close';
        const showSearch = !touch || items.length > 8;
        if (!showSearch) search.classList.add('ss-hidden');
        pop.append(search, list);
        const isTree = items.some((item) => item.hasChildren);
        if (isTree) {
            foot.textContent = touch ? '' : '← → close / open · Enter pick';
            foot.classList.add('ss-foot-tree');
        }
        const closeAll = document.createElement('button');
        closeAll.type = 'button';
        closeAll.tabIndex = -1;
        closeAll.className = 'ss-all';
        if (isTree) foot.append(closeAll);
        if (!touch || isTree) pop.append(foot);
        (select.closest('dialog') || document.body).append(pop);

        let shown = [];
        let active = 0;
        let closed = readClosed();
        // The main category of the chosen subcategory starts open, so the choice is visible
        const chosen = items.find((item) => item.option.selected);
        if (chosen?.parentKey) closed.delete(chosen.parentKey);
        const setClosed = (item, isClosed) => {
            if (!item?.hasChildren || closed.has(item.key) === isClosed) return;
            closed[isClosed ? 'add' : 'delete'](item.key);
            saveClosed(closed);
            active = Math.max(0, items.filter((other) => !other.parentKey || !closed.has(other.parentKey)).indexOf(item));
            draw();
        };
        const draw = () => {
            const query = search.value.trim().toLowerCase();
            shown = items.filter((item) => (query
                ? `${item.label} ${item.parent} ${item.group}`.toLowerCase().includes(query)
                : !item.parentKey || !closed.has(item.parentKey)));
            closeAll.textContent = items.every((item) => !item.hasChildren || closed.has(item.key)) ? 'Open all' : 'Close all';
            closeAll.classList.toggle('hidden', query !== '');
            if (active >= shown.length) active = shown.length - 1;
            if (active < 0) active = 0;
            const scrolled = list.scrollTop;
            list.replaceChildren();
            let lastGroup = null;
            shown.forEach((item, index) => {
                if (item.group && item.group !== lastGroup && !query) {
                    const heading = document.createElement('div');
                    heading.className = 'ss-group';
                    heading.textContent = item.group;
                    list.append(heading);
                }
                lastGroup = item.group;
                const row = document.createElement('div');
                row.className = 'ss-opt';
                row.dataset.index = index;
                row.setAttribute('role', 'option');
                if (item.parent) row.classList.add('ss-sub');
                if (item.disabled) row.classList.add('ss-off');
                if (index === active) row.classList.add('ss-act');
                if (item.option.selected) row.classList.add('ss-sel');
                const label = document.createElement('span');
                label.textContent = item.label;
                row.append(label);
                if (item.hasChildren && !query) {
                    const arrow = document.createElement('button');
                    arrow.type = 'button';
                    arrow.tabIndex = -1;
                    arrow.className = 'ss-arrow';
                    arrow.setAttribute('aria-label', `${closed.has(item.key) ? 'Open' : 'Close'} ${item.label}`);
                    arrow.textContent = closed.has(item.key) ? '▸' : '▾';
                    row.append(arrow);
                }
                if (item.parent && query) {
                    const parent = document.createElement('span');
                    parent.className = 'ss-par';
                    parent.textContent = `in ${item.parent}`;
                    row.append(parent);
                }
                list.append(row);
            });
            if (!shown.length) {
                const empty = document.createElement('div');
                empty.className = 'ss-empty';
                empty.textContent = `Nothing matches "${search.value}"`;
                list.append(empty);
            }
            // Only the list scrolls, from where it was: scrollIntoView would also move the page
            list.scrollTop = scrolled;
            const row = list.querySelector('.ss-act')?.getBoundingClientRect();
            const box = list.getBoundingClientRect();
            if (row && row.top < box.top) list.scrollTop -= box.top - row.top;
            else if (row && row.bottom > box.bottom) list.scrollTop += row.bottom - box.bottom;
        };
        // The list always opens BELOW its field and never flips above, even while typing
        // filters it (a flipping list was confusing). See .ai/rules/resources.md.
        const place = () => {
            const rect = button.getBoundingClientRect();
            pop.style.minWidth = `${rect.width}px`;
            const now = pop.getBoundingClientRect();
            const left = Math.max(8, Math.min(rect.left, window.innerWidth - now.width - 8));
            const shift = (side, distance) => {
                if (Math.abs(distance) >= 0.5) pop.style[side] = `${(parseFloat(pop.style[side]) || 0) + distance}px`;
            };
            shift('left', left - now.left);
            shift('top', rect.bottom + 4 - now.top);
        };
        // The bottom of what can be seen: the top of the keyboard when a phone shows one
        const seenBottom = () => {
            const view = window.visualViewport;
            return view && view.scale < 1.01 ? Math.min(window.innerHeight, view.offsetTop + view.height) : window.innerHeight;
        };
        // In a pop-up or a sticky bar the list is fixed to the screen. On the page it is part of the page,
        // so it scrolls together with its field instead of following it a moment later.
        let onPage = !select.closest('dialog');
        for (let box = button; onPage && box && box !== document.body; box = box.parentElement) {
            onPage = !['fixed', 'sticky'].includes(getComputedStyle(box).position);
        }
        // On opening (and when the keyboard comes up) the page, or the scrolling box around the field, is
        // scrolled so the list fits below; if it still can't, the list gets shorter.
        const settle = (mayScroll) => {
            pop.style.position = 'fixed';
            list.style.maxHeight = '';
            place();
            const rest = pop.offsetHeight - list.offsetHeight;
            const room = () => seenBottom() - button.getBoundingClientRect().bottom - 12;
            const missing = pop.offsetHeight - room();
            if (mayScroll && missing > 0) {
                let box = button.parentElement;
                while (box && box !== document.body && !(/(auto|scroll)/.test(getComputedStyle(box).overflowY) && box.scrollHeight > box.clientHeight)) {
                    box = box.parentElement;
                }
                const isBox = box && box !== document.body;
                // The field itself stays in view, under the top bar
                const top = isBox ? box.getBoundingClientRect().top : document.querySelector('.app-body header')?.getBoundingClientRect().bottom || 0;
                const most = Math.max(0, button.getBoundingClientRect().top - top - 8);
                (isBox ? box : window).scrollBy({ top: Math.min(missing, most), behavior: 'instant' });
            }
            const tallest = parseFloat(getComputedStyle(list).maxHeight);
            list.style.maxHeight = `${Math.max(96, Math.min(tallest, room() - rest))}px`;
            if (onPage) pop.style.position = 'absolute';
            place();
        };
        // Never closed by a new page size: a phone changes it when the keyboard opens or the address bar hides
        let fullHeight = seenBottom();
        const resized = () => {
            fullHeight = Math.max(fullHeight, seenBottom());
            settle(document.activeElement === search && seenBottom() < fullHeight - 120);
        };
        const move = (step) => {
            if (!shown.length) return;
            let next = active;
            do { next += step; } while (shown[next] && shown[next].disabled);
            if (shown[next]) { active = next; draw(); }
        };
        const pick = (item, moveOn) => {
            if (!item || item.disabled) return;
            const changed = nativeValue.get.call(select) !== item.option.value;
            nativeValue.set.call(select, item.option.value);
            close(true);
            if (changed) {
                select.dispatchEvent(new Event('input', { bubbles: true }));
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            paint(select);
            if (moveOn && select.dataset.ssStay === undefined) window.focusNextField(button);
        };

        search.value = typed;
        active = Math.max(0, items.filter((item) => !item.parentKey || !closed.has(item.parentKey)).findIndex((item) => item.option.selected));
        if (typed) active = 0;
        draw();
        settle(true);
        current = { select, button, pop, place, resized };
        button.setAttribute('aria-expanded', 'true');
        list.tabIndex = -1;
        // On a phone the keyboard comes up only when the search box is tapped
        (showSearch && (!touch || typed) ? search : list).focus({ preventScroll: true });

        const onKey = (event) => {
            event.stopPropagation();
            if (showSearch && event.key.length === 1 && !event.ctrlKey && !event.metaKey) search.focus({ preventScroll: true });
            if (event.key === 'ArrowDown') { event.preventDefault(); move(1); }
            else if (event.key === 'ArrowUp') { event.preventDefault(); move(-1); }
            else if (event.key === 'Home') { event.preventDefault(); active = 0; draw(); }
            else if (event.key === 'End') { event.preventDefault(); active = shown.length - 1; draw(); }
            else if (isTree && !search.value && event.key === 'ArrowLeft') {
                event.preventDefault();
                const item = shown[active];
                setClosed(item?.parentKey ? items.find((other) => other.key === item.parentKey) : item, true);
            } else if (isTree && !search.value && event.key === 'ArrowRight') { event.preventDefault(); setClosed(shown[active], false); }
            else if (event.key === 'Enter') { event.preventDefault(); pick(shown[active], true); }
            else if (event.key === 'Escape') { event.preventDefault(); close(true); }
            else if (event.key === 'Tab') { close(true); }
        };
        search.addEventListener('keydown', onKey);
        list.addEventListener('keydown', onKey);
        search.addEventListener('input', () => { active = 0; list.scrollTop = 0; draw(); place(); });
        closeAll.addEventListener('mousedown', (event) => {
            event.preventDefault();
            const mains = items.filter((item) => item.hasChildren);
            const openAgain = mains.every((item) => closed.has(item.key));
            mains.forEach((item) => closed[openAgain ? 'delete' : 'add'](item.key));
            saveClosed(closed);
            active = 0;
            draw();
        });
        list.addEventListener('mousedown', (event) => {
            const row = event.target.closest('.ss-opt');
            event.preventDefault();
            if (row && event.target.closest('.ss-arrow')) {
                const item = shown[Number(row.dataset.index)];
                setClosed(item, !closed.has(item.key));
            } else if (row) pick(shown[Number(row.dataset.index)], false);
        });
    };

    function paint(select) {
        const button = select.ssButton;
        if (!button) return;
        const option = select.options[nativeIndex.get.call(select)];
        const value = button.querySelector('.ss-value');
        const isPlaceholder = !option || option.value === '';
        value.textContent = option ? textOf(option) : '';
        if (option?.dataset.parentId) {
            const parent = [...select.options].find((item) => item.value === option.dataset.parentId);
            if (parent) value.textContent = `${textOf(parent)} → ${textOf(option)}`;
        }
        button.classList.toggle('ss-placeholder', isPlaceholder);
        button.disabled = select.disabled;
        button.classList.toggle('hidden', select.classList.contains('hidden'));
    }

    const enhance = (select) => {
        if (select.ssButton || select.matches(SKIP) || !select.closest('form')) return;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = `${select.className.replace(/\bhidden\b/g, '')} ss-btn`;
        button.setAttribute('aria-haspopup', 'listbox');
        button.setAttribute('aria-expanded', 'false');
        if (select.getAttribute('aria-label')) button.setAttribute('aria-label', select.getAttribute('aria-label'));
        const value = document.createElement('span');
        value.className = 'ss-value';
        const caret = document.createElement('span');
        caret.className = 'ss-caret';
        caret.setAttribute('aria-hidden', 'true');
        caret.textContent = '▾';
        button.append(value, caret);

        select.ssButton = button;
        select.classList.add('ss-native');
        select.tabIndex = -1;
        select.setAttribute('aria-hidden', 'true');
        // Before the select, so code that looks at the select's next sibling ("Other" box) still works
        select.insertAdjacentElement('beforebegin', button);

        Object.defineProperty(select, 'value', {
            configurable: true,
            get: () => nativeValue.get.call(select),
            set: (next) => { nativeValue.set.call(select, next); paint(select); },
        });
        Object.defineProperty(select, 'selectedIndex', {
            configurable: true,
            get: () => nativeIndex.get.call(select),
            set: (next) => { nativeIndex.set.call(select, next); paint(select); },
        });

        new MutationObserver(() => paint(select)).observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'class'] });
        select.addEventListener('change', () => paint(select));
        select.addEventListener('focus', () => button.focus());
        select.addEventListener('invalid', () => {
            button.classList.add('ss-invalid');
            button.focus();
            window.showToast?.(`Choose ${select.closest('label, div')?.querySelector('label')?.textContent?.trim() || 'an option'}`, 'error');
        });
        select.form?.addEventListener('reset', () => setTimeout(() => paint(select)));

        button.addEventListener('click', () => (current?.select === select ? close(true) : open(select, button)));
        button.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.altKey || event.metaKey) return;
            if (event.key === 'Enter' && event.shiftKey) {
                event.preventDefault();
                window.focusNextField(button, -1);
            } else if (['Enter', 'ArrowDown', ' '].includes(event.key)) {
                event.preventDefault();
                event.stopPropagation();
                open(select, button);
            } else if (event.key.length === 1 && /\S/.test(event.key) && event.key !== '?') {
                event.preventDefault();
                open(select, button, event.key);
            }
        });
        button.addEventListener('focus', () => button.classList.remove('ss-invalid'));
        paint(select);
    };

    window.enhanceSelects = (root = document) => {
        if (root instanceof HTMLSelectElement) return enhance(root);
        root.querySelectorAll?.('form select').forEach(enhance);
    };

    document.addEventListener('mousedown', (event) => {
        // The path, not contains(): an arrow click redraws the list, so its target is already gone
        if (current && !event.composedPath().includes(current.pop) && event.target !== current.button && !current.button.contains(event.target)) close();
    });
    window.addEventListener('resize', () => current?.resized());
    window.visualViewport?.addEventListener('resize', () => current?.resized());
    document.addEventListener('scroll', (event) => {
        if (current && !current.pop.contains(event.target)) current.place();
    }, true);

    document.addEventListener('DOMContentLoaded', () => {
        window.enhanceSelects();
        // Selects added later (payer rows, payment lines, pop-ups) are enhanced as they appear
        new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((node) => {
            if (node.nodeType !== 1) return;
            if (node.matches('select')) enhance(node);
            else window.enhanceSelects(node);
        }))).observe(document.body, { childList: true, subtree: true });
    });
})();

// Live "now" time fields (global): an <input type="time" data-now> that is empty on load shows the
// current time and follows the clock each minute until you change it; on save it takes the exact
// current time. Add forms use data-now; Edit forms never do (they keep the saved time).
(function () {
    const live = new Set();
    const now = () => {
        const date = new Date();
        return `${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`;
    };
    const refresh = () => live.forEach((input) => { input.value = now(); });

    window.trackNowTime = function (input) {
        if (!input || input.dataset.nowBound) return;
        input.dataset.nowBound = '1';
        if (input.value !== '') return;
        input.value = now();
        live.add(input);
        const stop = (event) => { if (event.isTrusted) live.delete(input); };
        input.addEventListener('input', stop);
        input.addEventListener('change', stop);
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('input[type="time"][data-now]').forEach(window.trackNowTime);
    });
    setInterval(refresh, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
    document.addEventListener('submit', (event) => {
        live.forEach((input) => { if (event.target.contains(input)) input.value = now(); });
    }, true);
})();

// Field-by-field validation for every form (shared). On submit each field's HTML rules (required,
// min, max, maxlength, type) are checked, plus a form's own checks from form.feCheck() (a list of
// { field | control, message }). Each problem is shown right under its field, the field is outlined
// red, a short summary sits by Save and the cursor lands on the first wrong field; nothing is sent.
// A message clears as soon as its field is fixed. Server errors (<x-field-errors />) are shown the
// same way on the form that was sent. Opt out with data-no-fe on the form. See .ai/rules/js.md.
(function () {
    const SKIP_FORM = '[data-no-fe]';
    const LAST_FORM = 'fe:last-form';
    const states = new WeakMap();
    let uid = 0;

    const visible = (element) => !!element && element.getClientRects().length > 0;
    const clean = (text) => (text || '').replace(/\s+/g, ' ').replace(/[*:]/g, '').replace(/\b(optional|required)\b/gi, '').replace(/\(\s*\)/g, '').trim().replace(/(\.{2,}|…)$/, '').trim();
    const lower = (text) => (/^[A-Z]{2,}/.test(text) ? text : text.charAt(0).toLowerCase() + text.slice(1));
    const humanize = (name = '') => name.replace(/\]/g, '').split('[').pop().replace(/_id$/, '').replace(/[_-]+/g, ' ').trim() || 'this field';
    const controlOf = (field) => field.ssButton || field.feControl || field;

    function labelText(label) {
        const copy = label.cloneNode(true);
        copy.querySelectorAll('input, select, textarea, button, kbd, small, a, i, .xf-k, .xf-opt, .xf-link, .fe-msg, [aria-hidden="true"]').forEach((node) => node.remove());
        return clean(copy.textContent).split(/\s[·—–(]\s?/)[0].slice(0, 60).trim();
    }

    function labelOf(field) {
        if (field.dataset?.feLabel) return field.dataset.feLabel;
        if (field.getAttribute?.('aria-label')) return clean(field.getAttribute('aria-label'));
        if (field.id) {
            const label = document.querySelector(`label[for="${CSS.escape(field.id)}"]`);
            if (label && labelText(label)) return labelText(label);
        }
        const wrap = field.closest?.('label');
        if (wrap && labelText(wrap)) return labelText(wrap);
        let parent = (field.ssButton || field).parentElement;
        for (let depth = 0; parent && depth < 3 && parent.tagName !== 'FORM'; depth++, parent = parent.parentElement) {
            const label = parent.querySelector(':scope > label, :scope > .xf-l, :scope > [data-fe-label-text]');
            if (label && !label.contains(field) && labelText(label)) return labelText(label);
        }
        if (field.placeholder && !/^[\d.,₹\s]+$/.test(field.placeholder)) return clean(field.placeholder.split(/\s\(|e\.g\./i)[0]) || humanize(field.name);
        return humanize(field.name);
    }

    function messageFor(field) {
        const validity = field.validity;
        if (!validity || validity.valid) return '';
        if (field.dataset.feMsg && (validity.valueMissing || validity.rangeUnderflow)) return field.dataset.feMsg;
        const label = labelOf(field);
        const name = lower(label);
        const type = field.type;
        if (validity.valueMissing) {
            if (type === 'checkbox') return 'Tick this to continue.';
            if (type === 'file') return `Choose the ${name}.`;
            if (type === 'radio' || field.tagName === 'SELECT' || ['date', 'time', 'datetime-local', 'month'].includes(type)) return `Pick the ${name}.`;
            return `Enter the ${name}.`;
        }
        if (validity.badInput) return `Enter a valid ${name}.`;
        if (validity.typeMismatch) {
            if (type === 'email') return 'Enter a valid email address.';
            if (type === 'url') return 'Enter a full link, starting with https://.';
            return `Enter a valid ${name}.`;
        }
        if (validity.rangeUnderflow) {
            if (['date', 'time', 'datetime-local', 'month'].includes(type)) return `${label} must be ${field.min} or later.`;
            return Number(field.min) > 0 && Number(field.min) <= 0.01 ? `${label} must be more than 0.` : `${label} must be at least ${field.min}.`;
        }
        if (validity.rangeOverflow) {
            if (['date', 'time', 'datetime-local', 'month'].includes(type)) return `${label} must be ${field.max} or earlier.`;
            return `${label} can be at most ${field.max}.`;
        }
        if (validity.tooLong) return `${label} can be at most ${field.maxLength} characters.`;
        if (validity.tooShort) return `${label} needs at least ${field.minLength} characters.`;
        if (validity.patternMismatch) return field.title || `${label} is not in the right format.`;
        if (validity.customError) return field.validationMessage;
        return ''; // stepMismatch: the server accepts any decimals, so the browser's step is not enforced
    }

    function nativeProblems(form) {
        const problems = [];
        const radios = new Set();
        for (const field of form.elements) {
            if (!field.willValidate || field.disabled || field.type === 'hidden') continue;
            if (field.type === 'radio') {
                if (radios.has(field.name)) continue;
                radios.add(field.name);
            } else if (!visible(controlOf(field))) {
                continue;
            }
            const message = messageFor(field);
            if (message) problems.push({ field, message });
        }
        return problems;
    }

    function customProblems(form, event) {
        if (typeof form.feCheck !== 'function') return [];
        return (form.feCheck(event) || []).filter((problem) => problem && problem.message);
    }

    function anchorOf(field, control) {
        const custom = field.closest?.('[data-fe-anchor]');
        if (custom) return custom;
        if (field.type === 'checkbox' || field.type === 'radio') return field.closest('label') || field;
        if (field.tagName === 'SELECT') {
            const box = field.parentElement?.querySelector(`:scope > [data-other-box-for="${CSS.escape(field.name)}"]`);
            return box && !box.classList.contains('hidden') ? box : field;
        }
        return control.closest('.xf-money') || control;
    }

    // A field that is a cell of a grid gets a wrapper first, so its message sits under it in the same
    // cell; in a one-line flex row the message goes under the row.
    function place(msg, field, anchor) {
        const parent = anchor.parentElement;
        const style = parent && !parent.classList.contains('fe-wrap') ? getComputedStyle(parent) : null;
        if (style && style.display.includes('grid')) {
            const nodes = field.tagName === 'SELECT' && anchor !== field.closest('label')
                ? [field.ssButton, field, parent.querySelector(`:scope > [data-other-box-for="${CSS.escape(field.name)}"]`)].filter((node) => node && node.parentElement === parent)
                : [anchor];
            const wrap = document.createElement('div');
            wrap.className = 'fe-wrap';
            nodes.forEach((node) => [...node.classList].filter((name) => /(^|:)(col|row)-(span|start|end)/.test(name)).forEach((name) => wrap.classList.add(name)));
            nodes[0].before(wrap);
            wrap.append(...nodes);
            wrap.append(msg);
            return;
        }
        if (style && style.display.includes('flex') && !style.flexDirection.startsWith('column')) {
            if (style.flexWrap === 'wrap') { msg.style.flexBasis = '100%'; anchor.insertAdjacentElement('afterend', msg); }
            else parent.insertAdjacentElement('afterend', msg);
            return;
        }
        anchor.insertAdjacentElement('afterend', msg);
    }

    function summarySlot(form, create) {
        let slot = form.querySelector('[data-fe-summary]') || form.querySelector('.xf-msg');
        if (slot || !create) return slot;
        const buttons = [...form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]')].filter(visible);
        const submit = buttons[buttons.length - 1];
        slot = document.createElement('p');
        slot.className = 'fe-summary';
        slot.dataset.feSummary = '';
        slot.setAttribute('role', 'alert');
        if (!submit) form.append(slot);
        else (submit.parentElement !== form ? submit.parentElement : submit).insertAdjacentElement('afterend', slot);
        return slot;
    }

    function paintSummary(form) {
        const state = states.get(form);
        const entries = state ? [...state.fields.values()] : [];
        const loose = state ? state.loose : [];
        const count = entries.length + loose.length;
        // A single field message is enough on its own; a summary is added for two or more, or for errors with no field
        const slot = summarySlot(form, count > 1 || loose.length > 0);
        if (!slot) return;
        if (count === 0) slot.textContent = '';
        else if (count === 1) slot.textContent = entries[0]?.message || loose[0];
        else slot.textContent = `Fix ${count} fields: ${[...entries.map((entry) => entry.label), ...loose].filter(Boolean).join(' · ')}`;
    }

    function removeEntry(entry) {
        entry.msg.remove();
        entry.control.classList.remove('fe-bad');
        entry.control.removeAttribute('aria-invalid');
        if (entry.control.getAttribute('aria-describedby') === entry.msg.id) entry.control.removeAttribute('aria-describedby');
    }

    function clear(form, field = null) {
        const state = states.get(form);
        if (!state) return;
        if (field) {
            const entry = state.fields.get(field);
            if (!entry) return;
            removeEntry(entry);
            state.fields.delete(field);
        } else {
            state.fields.forEach(removeEntry);
            state.fields.clear();
            state.loose = [];
        }
        paintSummary(form);
    }

    function reveal(form) {
        form.dispatchEvent(new CustomEvent('fe:reveal', { bubbles: true }));
        if (visible(form)) return;
        for (let node = form; node && node !== document.body; node = node.parentElement) {
            if (node.classList.contains('hidden') && (node.matches('[data-fe-reveal], .fixed, dialog') || node === form)) node.classList.remove('hidden');
        }
    }

    function focusFirst(form) {
        const state = states.get(form);
        const first = state && state.fields.values().next().value;
        if (!first) return;
        reveal(form);
        const target = first.control;
        target.scrollIntoView({ block: 'center', behavior: 'instant' });
        target.focus({ preventScroll: true });
    }

    const byPosition = (a, b) => {
        const left = a.control || a.field;
        const right = b.control || b.field;
        if (!left || !right) return left ? -1 : right ? 1 : 0;
        return left.compareDocumentPosition(right) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1;
    };

    function show(form, problems, { focus = true, server = false } = {}) {
        clear(form);
        const state = { fields: new Map(), loose: [] };
        states.set(form, state);
        problems.forEach((problem) => {
            const field = problem.field || problem.control;
            if (!field) { state.loose.push(problem.message); return; }
            if (state.fields.has(field)) return;
            const control = problem.control || controlOf(field);
            const msg = document.createElement('p');
            msg.className = 'fe-msg';
            msg.id = `fe-msg-${++uid}`;
            msg.textContent = problem.message;
            place(msg, field, anchorOf(field, control));
            control.classList.add('fe-bad');
            control.setAttribute('aria-invalid', 'true');
            control.setAttribute('aria-describedby', msg.id);
            state.fields.set(field, {
                control, msg, message: problem.message, server: server || !!problem.server,
                label: problem.label || (problem.field ? labelOf(problem.field) : labelText(control.closest('.xf-f, label, div') || control)),
            });
        });
        paintSummary(form);
        if (focus) focusFirst(form);
        form.dispatchEvent(new CustomEvent('fe:invalid', { bubbles: true }));
    }

    // A message clears as soon as its field is fixed (server messages: as soon as it changes)
    function recheck(event) {
        const target = event.target;
        const form = target.form || target.closest?.('form');
        const state = form && states.get(form);
        if (!state || state.fields.size === 0) return;
        let custom = null;
        state.fields.forEach((entry, field) => {
            const touched = field === target || entry.control === target || entry.control.contains(target)
                || (field.type === 'radio' && target.name === field.name);
            if (!touched) return;
            if (entry.server) { clear(form, field); return; }
            let message = field instanceof HTMLElement && field.validity ? messageFor(field) : '';
            if (!message) {
                custom ??= customProblems(form, null);
                message = custom.find((problem) => (problem.field || problem.control) === field)?.message || '';
            }
            if (!message) clear(form, field);
            else if (message !== entry.message) { entry.message = message; entry.msg.textContent = message; paintSummary(form); }
        });
    }
    ['input', 'change'].forEach((type) => document.addEventListener(type, recheck, true));
    document.addEventListener('click', (event) => setTimeout(() => recheck(event)), true);
    document.addEventListener('keyup', (event) => { if (!event.target.matches?.('input, textarea')) recheck(event); }, true);

    function keyOf(form) {
        if (form.id) return `#${form.id}`;
        const action = form.getAttribute('action') || '';
        const same = [...document.forms].filter((other) => !other.id && (other.getAttribute('action') || '') === action);
        return `${action}|${same.indexOf(form)}`;
    }

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form.matches(SKIP_FORM)) return;
        if (event.submitter?.hasAttribute('formnovalidate')) return;
        const problems = [...nativeProblems(form), ...customProblems(form, event)];
        if (problems.length) {
            event.preventDefault();
            event.stopImmediatePropagation();
            show(form, problems);
            return;
        }
        clear(form);
        try { sessionStorage.setItem(LAST_FORM, JSON.stringify({ path: location.pathname, key: keyOf(form) })); } catch { /* private mode */ }
    }, true);

    // Our messages replace the browser's bubbles on every form
    const takeOver = (root) => {
        if (root instanceof HTMLFormElement) root.noValidate = true;
        root.querySelectorAll?.('form').forEach((form) => { form.noValidate = true; });
    };

    function locate(form, key) {
        const parts = key.split('.');
        const name = parts[0] + parts.slice(1).map((part) => `[${part}]`).join('');
        for (const candidate of [name, `${name}[]`]) {
            const fields = [...form.querySelectorAll(`[name="${CSS.escape(candidate)}"]`)].filter((field) => !field.disabled && field.type !== 'hidden');
            const field = fields.find((item) => visible(controlOf(item))) || fields[0];
            if (field) return { field };
        }
        for (let length = parts.length; length > 0; length--) {
            const control = form.querySelector(`[data-fe-for="${CSS.escape(parts.slice(0, length).join('.'))}"]`);
            if (control) return { control };
        }
        return {};
    }

    function applyServerErrors() {
        const node = document.getElementById('fe-server');
        let last = null;
        try { last = JSON.parse(sessionStorage.getItem(LAST_FORM) || 'null'); sessionStorage.removeItem(LAST_FORM); } catch { /* ignore */ }
        if (!node) return;
        let errors = {};
        try { errors = JSON.parse(node.textContent).errors || {}; } catch { return; }
        const keys = Object.keys(errors);
        if (keys.length === 0) return;
        const forms = [...document.forms].filter((form) => !form.matches(SKIP_FORM));
        let form = last && last.path === location.pathname ? forms.find((item) => keyOf(item) === last.key) : null;
        if (!form) {
            let best = 0;
            forms.forEach((item) => {
                const score = keys.filter((key) => locate(item, key).field || locate(item, key).control).length;
                if (score > best) { best = score; form = item; }
            });
        }
        if (!form) return;
        const problems = keys.map((key) => ({ ...locate(form, key), message: errors[key][0] })).sort(byPosition);
        reveal(form);
        show(form, problems, { server: true });
        // The list at the top of a form is only needed for errors that have no field of their own
        if (problems.every((problem) => problem.field || problem.control)) form.querySelectorAll('.xf-errors').forEach((box) => box.classList.add('hidden'));
    }

    document.addEventListener('DOMContentLoaded', () => {
        takeOver(document);
        new MutationObserver((records) => records.forEach((record) => record.addedNodes.forEach((added) => {
            if (added.nodeType === 1) takeOver(added);
        }))).observe(document.body, { childList: true, subtree: true });
        // After every page script has built its form (payment lines, payer cards)
        setTimeout(applyServerErrors);
    });

    window.formErrors = {
        show, clear, labelOf,
        check: (form) => [...nativeProblems(form), ...customProblems(form, null)],
    };
})();

// Simple .xf forms (vehicle Add / Edit, odometer reading): data-xf-keys on the form.
//  - Enter moves to the next field (Shift+Enter: previous) and never saves; Ctrl+Enter saves.
//  - .xf-chips[data-pick-for="field"] is a chip strip for that hidden input: click, 1–9 or ← →.
//  - .xf-row[data-switch="field"] is an on/off row for that hidden input (1 / 0); Space or a click switches it.
(function () {
    function initChips(form, box) {
        const input = form.querySelector(`input[name="${CSS.escape(box.dataset.pickFor)}"]`);
        if (!input) return;
        const items = () => [...box.querySelectorAll('[data-pick]')];
        const paint = () => items().forEach((item) => item.classList.toggle('on', item.dataset.pick === input.value));
        const pick = (value) => {
            if (value === undefined) return;
            input.value = value;
            paint();
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };
        box.addEventListener('click', (event) => {
            const item = event.target.closest('[data-pick]');
            if (!item) return;
            pick(item.dataset.pick);
            box.focus();
        });
        box.addEventListener('keydown', (event) => {
            if (event.ctrlKey || event.altKey || event.metaKey) return;
            const keys = items().map((item) => item.dataset.pick);
            const index = keys.indexOf(input.value);
            if (/^[1-9]$/.test(event.key) && keys[Number(event.key) - 1] !== undefined) { event.preventDefault(); pick(keys[Number(event.key) - 1]); }
            else if (event.key === 'ArrowRight') { event.preventDefault(); pick(keys[Math.min(keys.length - 1, index + 1)]); }
            else if (event.key === 'ArrowLeft') { event.preventDefault(); pick(keys[Math.max(0, index - 1)]); }
            else if (event.key === 'Enter') { event.preventDefault(); event.stopPropagation(); window.focusNextField(box, event.shiftKey ? -1 : 1); }
        });
        box.xfPaint = paint;
        paint();
    }

    function initSwitch(form, row) {
        const input = form.querySelector(`input[type="hidden"][name="${CSS.escape(row.dataset.switch)}"]`);
        const head = row.querySelector('.xf-row-h');
        if (!input || !head) return;
        const paint = () => row.classList.toggle('open', input.value === '1');
        head.addEventListener('click', () => {
            input.value = input.value === '1' ? '0' : '1';
            paint();
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        row.xfPaint = paint;
        paint();
    }

    function initSimpleForm(form) {
        form.querySelectorAll('.xf-chips[data-pick-for]').forEach((box) => initChips(form, box));
        form.querySelectorAll('.xf-row[data-switch]').forEach((row) => initSwitch(form, row));
        form.addEventListener('keydown', (event) => {
            const target = event.target;
            if (event.ctrlKey && event.key === 'Enter') {
                event.preventDefault();
                form.requestSubmit(form.querySelector('[data-xf-save]') || undefined);
                return;
            }
            if (event.altKey || event.ctrlKey || event.metaKey || event.key !== 'Enter' || target.tagName === 'TEXTAREA') return;
            // Enter never saves: from a field or an option row it moves on
            if (target.matches('input, .xf-row-h')) {
                event.preventDefault();
                window.focusNextField(target, event.shiftKey ? -1 : 1);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('form[data-xf-keys]').forEach(initSimpleForm));
})();

/* Tabs that scroll sideways on a phone: start with the open one in view. Only the strip moves, never the page. */
document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('.scroll-tabs').forEach((strip) => {
    const open = strip.querySelector('[aria-current="page"], .is-on');
    if (open && strip.scrollWidth > strip.clientWidth) {
        const at = open.getBoundingClientRect();
        const box = strip.getBoundingClientRect();
        strip.scrollLeft += at.left - box.left - (box.width - at.width) / 2;
    }
}));

/* A chart that is still moving while the page changes size can miss the new size and stay too wide. */
let chartTimer = null;
window.addEventListener('resize', () => {
    clearTimeout(chartTimer);
    chartTimer = setTimeout(() => Object.values(Chart.instances).forEach((chart) => {
        const box = chart.canvas?.parentElement;
        if (box?.clientWidth && chart.width > box.clientWidth) chart.resize();
    }), 400);
});
