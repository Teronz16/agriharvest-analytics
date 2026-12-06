/*
 * AquaRoute: client-side JavaScript (one file for all pages)
 * ---------------------------------------------------------------------------
 * The PHP pages only print the navbar. This file draws every tab into
 * <div id="view"> and talks to the server through api/index.php (fetch).
 *
 * Sections:
 *   1. Settings and small helpers        (CSRF, esc, peso, badge, MY_ROLE ...)
 *   2. api() and message helpers         (fetch wrapper, say, go)
 *   3. HTML builders                     (table, card, btn, opts)
 *   4. OpenStreetMap (Leaflet) modal     (showMap)
 *   5. Form validation and modal forms   (validate, ask, addrId)
 *   6. Login / register                  (index.php)
 *   7. Customer tabs
 *   8. Driver tabs
 *   9. Admin tabs
 *  10. Tabs, search filter, change password, start-up
 *
 * Each tab is a function stored in the object L (L.orders, L.profile ...).
 * Buttons use inline onclick="..." that call the window.* functions below.
 */


/* ===========================================================================
 * 1. Settings and small helpers
 * ======================================================================== */

// CSRF token printed by layout.php; sent with every request (see api()).
const CSRF = document.querySelector('meta[name=csrf]').content;

// Role of the logged-in user ('customer', 'driver', 'admin'); set by customer.php / driver.php / admin.php.
const MY_ROLE = window.ROLE || '';

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

// Short name for document.querySelector.
const $ = selector => document.querySelector(selector);

// Escape text before putting it into HTML (prevents XSS).
const esc = value => String(value ?? '').replace(/[&<>"']/g, ch => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
}[ch]));

// 25 -> "₱25.00"
const peso = amount => '₱' + Number(amount).toFixed(2);

// Colored status label (the color comes from the .b-<status> classes in style.css).
const badge = status => `<span class="badge b-${status}">${status}</span>`;

// Form -> plain object.
const formData = form => Object.fromEntries(new FormData(form));

// The tab functions. Filled in below: L.order, L.orders, L.profile ...
const L = {};


/* ===========================================================================
 * 2. api() and message helpers
 * ======================================================================== */

/**
 * Call the REST API.
 *   api('GET', 'orders')                      -> GET    api/index.php?r=orders
 *   api('PUT', 'orders', 5, {driver_id: 2})   -> PUT    api/index.php?r=orders&id=5
 *   api('POST', 'auth', 0, data, '&a=login')  -> extra query string at the end
 * Returns the JSON. Throws an Error with the server's message when the response is not OK.
 */
async function api(method, resource, id = 0, body = null, extra = '') {
    const url = `api/index.php?r=${resource}${id ? '&id=' + id : ''}${extra}`;

    const response = await fetch(url, {
        method: method,
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': CSRF},
        body: body ? JSON.stringify(body) : null,
    });

    const data = await response.json();
    if (!response.ok) {
        throw new Error(data.error || 'Request failed');
    }
    return data;
}

// Show a green (ok) or red (error) message at the top. say('') clears it.
function say(text, ok = true) {
    $('#msg').innerHTML = text
        ? `<div class="alert alert-${ok ? 'success' : 'danger'}">${esc(text)}</div>`
        : '';
}

// Run an action, show the success message (or the error), then reload the current tab.
async function go(action, okMessage, reload) {
    try {
        await action();
        say(okMessage);
        if (reload) reload();
    } catch (error) {
        say(error.message, false);
    }
}


/* ===========================================================================
 * 3. HTML builders
 * ======================================================================== */

/**
 * Table with a search box (when more than 5 rows).
 *   rows = array of objects from the API
 *   cols = [[heading, row => cellHtml], ...]
 */
const table = (rows, cols) => {
    if (!rows.length) {
        return '<p class="text-muted">Nothing here yet.</p>';
    }

    const search = rows.length > 5
        ? '<input class="form-control form-control-sm mb-2 tfilter" placeholder="Search...">'
        : '';
    const head = cols.map(col => `<th>${col[0]}</th>`).join('');
    const body = rows.map(row =>
        '<tr>' + cols.map(col => `<td>${col[1](row)}</td>`).join('') + '</tr>'
    ).join('');

    return `<div>
        ${search}
        <div class="table-responsive">
            <table class="table table-hover bg-white">
                <thead><tr>${head}</tr></thead>
                <tbody>${body}</tbody>
            </table>
        </div>
    </div>`;
};

// White card with a title.
const card = (title, content) =>
    `<div class="card aqua-card p-3 mb-3"><h5>${title}</h5>${content}</div>`;

// Small button. `js` is the code that runs on click; `attrs` adds extra HTML attributes.
const btn = (label, js, cls = 'btn-outline-primary', attrs = '') =>
    `<button class="btn btn-sm ${cls} me-1" ${attrs} onclick="${js}">${label}</button>`;

// <option> list from rows: value = row[valueKey], text = row[textKey].
const opts = (rows, valueKey, textKey) =>
    rows.map(row => `<option value="${row[valueKey]}">${esc(row[textKey])}</option>`).join('');

/**
 * Weather box (OpenWeatherMap through api/index.php?r=weather).
 * Returns '' when the weather is not available, so the page still works offline.
 */
const weatherBanner = async () => {
    try {
        const w = await api('GET', 'weather');
        if (!w.days || w.days.length < 2) return '';

        const [today, tomorrow] = w.days;
        const wet = Math.max(today.rain, tomorrow.rain) >= 60;
        return `<div class="alert alert-${wet ? 'warning' : 'info'} py-2">
            🌦 <b>${esc(w.city)}</b>: today ${today.rain}% chance of rain, ${today.temp}°C ·
            tomorrow ${tomorrow.rain}% chance of rain, ${tomorrow.temp}°C
            ${wet ? '<b>· Rain is likely, deliveries may be delayed.</b>' : ''}
        </div>`;
    } catch (error) {
        return '';
    }
};

const dayOpts = DAYS.map((day, i) => `<option value="${i}">${day}</option>`).join('');

// Address text followed by a "View map" link.
const withMapLink = address =>
    `${esc(address)}<br>
     <a href="#" class="small" data-addr="${esc(address)}"
        onclick="showMap(this.dataset.addr); return false">📍 View map</a>`;


/* ===========================================================================
 * 4. OpenStreetMap integration (Leaflet): map window with a marker for the address.
 *    The address is turned into coordinates by api/index.php?r=geocode (Nominatim).
 * ======================================================================== */
window.showMap = address => {
    const id = 'map' + Date.now();
    const q  = encodeURIComponent(address);

    document.body.insertAdjacentHTML('beforeend', `
        <div class="modal fade" id="${id}" tabindex="-1">
          <div class="modal-dialog modal-lg">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title">${esc(address)}</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body p-0">
                <div id="${id}-box" style="height:380px">
                  <p class="p-3 text-muted mb-0">Finding the address...</p>
                </div>
              </div>
              <div class="modal-footer">
                <span class="small text-muted me-auto" id="${id}-note"></span>
                <a class="btn btn-aqua" target="_blank" rel="noopener"
                   href="https://www.openstreetmap.org/search?query=${q}">Open in OpenStreetMap</a>
              </div>
            </div>
          </div>
        </div>`);

    const el = document.getElementById(id);
    el.addEventListener('hidden.bs.modal', () => { if (el._map) el._map.remove(); el.remove(); });   // clean up when closed

    // The map is drawn after the window is visible (Leaflet needs the real size of the box).
    el.addEventListener('shown.bs.modal', async () => {
        const box  = document.getElementById(`${id}-box`);
        const note = document.getElementById(`${id}-note`);
        try {
            const g = await api('GET', 'geocode', 0, null, '&q=' + q);
            if (!g.found) {
                box.innerHTML = '<p class="p-3 text-muted mb-0">Address not found on the map. Try "Open in OpenStreetMap".</p>';
                return;
            }
            box.innerHTML = '';
            const map = window.Leaflet.map(box).setView([g.lat, g.lon], g.approx ? 13 : 17);
            window.Leaflet.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            }).addTo(map);
            window.Leaflet.marker([g.lat, g.lon]).addTo(map).bindPopup(esc(address)).openPopup();
            el._map = map;
            map.invalidateSize();
            note.textContent = g.approx ? 'Approximate location (exact street not found).' : '';
        } catch (error) {
            box.innerHTML = '<p class="p-3 text-danger mb-0">The map could not be loaded.</p>';
        }
    });

    new bootstrap.Modal(el).show();
};


/* ===========================================================================
 * 5. Form validation and modal forms
 * ======================================================================== */

/**
 * Check a form before sending it. The server checks again (Validate class in PHP).
 *   rules = {fieldName: {req, email, min, len, phone}}
 * Shows a red message under each wrong field. Returns true when all fields are fine.
 */
function validate(form, rules) {
    let allOk = true;
    form.querySelectorAll('.invalid-feedback.js').forEach(old => old.remove());   // remove old messages

    for (const [name, rule] of Object.entries(rules)) {
        const field = form.elements[name];
        if (!field) continue;

        const value = field.value.trim();
        let message = '';

        if (rule.req && !value) {
            message = 'This field is required.';
        } else if (value && rule.email && !/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value)) {
            message = 'Enter a valid email address.';
        } else if (value && rule.min !== undefined && !(+value >= rule.min)) {
            message = 'Must be at least ' + rule.min + '.';
        } else if (value && rule.len && value.length < rule.len) {
            message = 'Use at least ' + rule.len + ' characters.';
        } else if (value && rule.phone && !/^[0-9+\-\s]{7,15}$/.test(value)) {
            message = 'Enter a valid phone number.';
        }

        field.classList.toggle('is-invalid', !!message);
        if (message) {
            allOk = false;
            field.insertAdjacentHTML('afterend', `<div class="invalid-feedback js">${message}</div>`);
        }
    }
    return allOk;
}

/**
 * Pop-up form with validation.
 *   fields = [{name, label, type, value, options, rules}, ...]
 *   onOk(values) runs when the form is valid and the user presses the button.
 */
function ask(title, fields, onOk, okLabel = 'Save') {
    const id = 'm' + Date.now();

    // One label + input (or select) per field
    const fieldHtml = f => {
        const input = f.options
            ? `<select class="form-select" name="${f.name}">${f.options}</select>`
            : `<input class="form-control" name="${f.name}" type="${f.type || 'text'}" value="${esc(f.value ?? '')}">`;
        return `<label class="form-label mt-2">${f.label}</label>${input}`;
    };

    document.body.insertAdjacentHTML('beforeend', `
        <div class="modal fade" id="${id}" tabindex="-1">
          <div class="modal-dialog">
            <form class="modal-content" novalidate>
              <div class="modal-header">
                <h5 class="modal-title">${title}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">${fields.map(fieldHtml).join('')}</div>
              <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-aqua">${okLabel}</button>
              </div>
            </form>
          </div>
        </div>`);

    const el    = document.getElementById(id);
    const modal = new bootstrap.Modal(el);
    const form  = el.querySelector('form');

    // Fields without their own rules are required.
    const rules = Object.fromEntries(fields.map(f => [f.name, f.rules || {req: true}]));

    form.onsubmit = e => {
        e.preventDefault();
        if (!validate(form, rules)) return;
        const values = formData(form);
        modal.hide();
        onOk(values);
    };
    el.addEventListener('hidden.bs.modal', () => el.remove());   // clean up when closed
    modal.show();
}

/**
 * Address for an order or schedule: either a typed new address (saved first)
 * or the chosen saved one. Returns the address id.
 */
async function addrId(values) {
    if ((values.new_address || '').trim()) {
        const list = await api('POST', 'addresses', 0, {label: 'Delivery', address: values.new_address});
        return Math.max(...list.map(a => +a.id));          // the newest address has the highest id
    }
    if (!values.address_id) {
        throw new Error('Choose a saved address or type a new one.');
    }
    return values.address_id;
}


/* ===========================================================================
 * 6. Login and register (index.php)
 * ======================================================================== */
document.querySelectorAll('[data-auth]').forEach(form => {
    form.addEventListener('submit', async e => {
        e.preventDefault();
        const mode = form.dataset.auth;               // 'login' or 'register'

        const rules = mode === 'login'
            ? {email: {req: 1, email: 1}, password: {req: 1}}
            : {name: {req: 1}, email: {req: 1, email: 1}, phone: {phone: 1}, password: {req: 1, len: 8}};
        if (!validate(form, rules)) return;

        try {
            const user = await api('POST', 'auth', 0, formData(form), '&a=' + mode);
            if (mode === 'login') {
                location = user.role + '.php';        // go to customer.php, driver.php or admin.php
            } else {
                say('Account created. You can log in now.');
                form.reset();
            }
        } catch (error) {
            say(error.message, false);
        }
    });
});


/* ===========================================================================
 * 7. Customer tabs (some are shared with the admin: orders, schedules, payments, gallons)
 * ======================================================================== */

// ----- New order -----
L.order = async () => {
    const [addresses, products] = await Promise.all([api('GET', 'addresses'), api('GET', 'products')]);
    const refill = products.find(p => p.type === 'refill');
    const newGal = products.find(p => p.type === 'new');
    const today  = new Date().toISOString().slice(0, 10);

    $('#view').innerHTML = (await weatherBanner()) + card('Place an order', `
        <form novalidate id="of" class="row g-2">
            <div class="col-md-6">
                <label>Saved address</label>
                <select class="form-select" name="address_id">
                    <option value="">Select saved address...</option>${opts(addresses, 'id', 'address')}
                </select>
            </div>
            <div class="col-md-6">
                <label>Or type a new address</label>
                <input class="form-control" name="new_address" placeholder="Street, barangay, city">
            </div>
            <div class="col-md-3">
                <label>Date</label>
                <input type="date" class="form-control" name="delivery_date" min="${today}" value="${today}" required>
            </div>
            <div class="col-md-3">
                <label>Time</label>
                <input type="time" class="form-control" name="delivery_time" value="09:00">
            </div>
            <div class="col-md-4">
                <label>Refills (${peso(refill.price)} each)</label>
                <input type="number" min="0" class="form-control" name="r" value="1">
            </div>
            <div class="col-md-4">
                <label>New gallons (${peso(newGal.price)} each)</label>
                <input type="number" min="0" class="form-control" name="n" value="0">
            </div>
            <div class="col-md-4 d-flex align-items-end"><div class="stat" id="tot"></div></div>
            <div class="col-12"><button class="btn btn-aqua">Place order</button></div>
        </form>`);

    const form = $('#of');

    // Live total price
    const showTotal = () => {
        $('#tot').textContent = peso(form.r.value * refill.price + form.n.value * newGal.price);
    };
    form.oninput = showTotal;
    showTotal();

    form.onsubmit = e => {
        e.preventDefault();
        const v = formData(form);

        if (!validate(form, {delivery_date: {req: 1}, r: {req: 1, min: 0}, n: {req: 1, min: 0}})) return;
        if (v.delivery_date < today)            return say('Delivery date must be today or later.', false);
        if (+v.r + +v.n < 1)                    return say('Add at least one gallon.', false);
        if (!v.address_id && !v.new_address.trim()) return say('Choose a saved address or type a new one.', false);

        go(async () => api('POST', 'orders', 0, {
            address_id:    await addrId(v),
            delivery_date: v.delivery_date,
            delivery_time: v.delivery_time,
            items: [
                {product_id: refill.id, qty: v.r},
                {product_id: newGal.id, qty: v.n},
            ],
        }), 'Order placed.', L.order);
    };
};

// ----- My orders -----
L.orders = async () => {
    const orders = await api('GET', 'orders');

    $('#view').innerHTML = card('Order history', table(orders, [
        ['#',       r => r.id],
        ['Date',    r => r.delivery_date + ' ' + r.delivery_time.slice(0, 5)],
        ['Items',   r => esc(r.items)],
        ['Total',   r => peso(r.total)],
        ['Status',  r => badge(r.status)],
        ['Payment', r => badge(r.pay_status)],
        ['',        r => ['pending', 'assigned', 'failed'].includes(r.status)
                         ? btn('Cancel', `cancelOrder(${r.id})`, 'btn-outline-danger')
                         : ''],
    ]));
};

window.cancelOrder = id =>
    confirm('Cancel this order?') && go(() => api('DELETE', 'orders', id), 'Order cancelled.', L.orders);

// ----- Schedules (customer creates them; admin sees all and can run the generator) -----
L.schedules = async () => {
    const [schedules, addresses] = await Promise.all([
        api('GET', 'schedules'),
        MY_ROLE === 'customer' ? api('GET', 'addresses') : [],
    ]);

    // Customer: "New schedule" form. Admin: "Run generator now" button.
    const topCard = MY_ROLE === 'customer'
        ? card('New schedule', `
            <form novalidate id="sf" class="row g-2">
                <div class="col-md-3">
                    <select class="form-select" name="frequency">
                        <option value="daily">Daily</option>
                        <option value="weekly">Weekly</option>
                        <option value="biweekly">Every 2 weeks</option>
                    </select>
                </div>
                <div class="col-md-2"><select class="form-select" name="day_of_week">${dayOpts}</select></div>
                <div class="col-md-2"><input type="time" class="form-control" name="delivery_time" value="09:00"></div>
                <div class="col-md-2"><input type="number" min="1" class="form-control" name="qty" value="1"></div>
                <div class="col-md-3">
                    <select class="form-select" name="address_id">
                        <option value="">Saved address...</option>${opts(addresses, 'id', 'address')}
                    </select>
                </div>
                <div class="col-12">
                    <input class="form-control" name="new_address" placeholder="...or type a new delivery address">
                </div>
                <div class="col-12">
                    <button class="btn btn-aqua">Save schedule</button>
                    <small class="text-muted">Orders are created automatically the day before.</small>
                </div>
            </form>`)
        : card('Automatic generation', btn('Run generator now', 'runGen()', 'btn-aqua'));

    // Columns (the admin also sees the customer name)
    const customerCol = MY_ROLE === 'admin' ? [['Customer', r => esc(r.customer)]] : [];
    const actions = r => {
        if (r.status === 'cancelled') return '';
        const first = r.status === 'active'
            ? btn('Pause', `sched(${r.id},'pause')`) + btn('Skip next', `sched(${r.id},'skip')`)
            : btn('Resume', `sched(${r.id},'resume')`);
        return first + btn('Cancel', `sched(${r.id},'cancel')`, 'btn-outline-danger');
    };

    $('#view').innerHTML = topCard + card('Schedules', table(schedules, [
        ...customerCol,
        ['Repeat',  r => r.frequency + (r.frequency === 'daily' ? '' : ' on ' + DAYS[r.day_of_week])],
        ['Time',    r => r.delivery_time.slice(0, 5)],
        ['Gallons', r => r.qty],
        ['Address', r => esc(r.address)],
        ['Status',  r => badge(r.status) + (+r.skip_next ? ' <small>skip next</small>' : '')],
        ['',        actions],
    ]));

    // Save a new schedule
    if ($('#sf')) {
        $('#sf').onsubmit = e => {
            e.preventDefault();
            const form = e.target;

            if (!validate(form, {qty: {req: 1, min: 1}})) return;
            if (!form.address_id.value && !form.new_address.value.trim()) {
                return say('Choose a saved address or type a new one.', false);
            }

            go(async () => {
                const v = formData(form);
                v.address_id = await addrId(v);
                await api('POST', 'schedules', 0, v);
            }, 'Schedule saved.', L.schedules);
        };
    }
};

window.sched = (id, action) =>
    go(() => api('PUT', 'schedules', id, {action}), 'Schedule updated.', L.schedules);

window.runGen = () => go(async () => {
    const result = await api('POST', 'schedules', 0, {}, '&a=run');
    say(result.generated + ' order(s) generated for tomorrow.');
}, '', L.schedules);

// ----- Payments (admin can mark as paid) -----
L.payments = async () => {
    const payments = await api('GET', 'payments');

    $('#view').innerHTML = card('Payments', table(payments, [
        ['Order',         r => '#' + r.order_id],
        ['Customer',      r => esc(r.customer)],
        ['Delivery date', r => r.delivery_date],
        ['Amount',        r => peso(r.amount)],
        ['Status',        r => badge(r.status)],
        ['Paid at',       r => r.paid_at || '-'],
        ['',              r => MY_ROLE === 'admin' && r.status === 'unpaid'
                               ? btn('Mark paid', `payOrder(${r.id})`, 'btn-aqua')
                               : ''],
    ]));
};

window.payOrder = id => go(() => api('PUT', 'payments', id), 'Payment recorded.', L.payments);

// ----- Profile: gallon balance, name/phone, addresses -----
L.profile = async () => {
    const [profile, addresses] = await Promise.all([api('GET', 'profile'), api('GET', 'addresses')]);

    const balanceCard = card('Gallon balance', `
        <div class="stat">${profile.balance} gallon(s)</div>
        <small class="text-muted">Gallons delivered to you minus empties returned.</small>`);

    const profileCard = card('Profile', `
        <form novalidate id="pf" class="row g-2">
            <div class="col-md-5"><input class="form-control" name="name" value="${esc(profile.name)}" required></div>
            <div class="col-md-4"><input class="form-control" name="phone" value="${esc(profile.phone)}"></div>
            <div class="col-md-3"><button class="btn btn-aqua w-100">Save</button></div>
        </form>`);

    // The Edit button keeps the address text in data-* attributes (safe even with quotes in the text).
    const editButton = r => btn('Edit', `editAddr(${r.id}, this)`, 'btn-outline-primary',
        `data-label="${esc(r.label)}" data-address="${esc(r.address)}"`);

    const addressCard = card('Delivery addresses',
        table(addresses, [
            ['Label',   r => esc(r.label)],
            ['Address', r => withMapLink(r.address)],
            ['',        r => editButton(r) + btn('Delete', `delAddr(${r.id})`, 'btn-outline-danger')],
        ]) + `
        <form novalidate id="af" class="row g-2">
            <div class="col-md-3"><input class="form-control" name="label" placeholder="Label (Home)" required></div>
            <div class="col-md-7"><input class="form-control" name="address" placeholder="Full address" required></div>
            <div class="col-md-2"><button class="btn btn-aqua w-100">Add</button></div>
        </form>`);

    $('#view').innerHTML = balanceCard + profileCard + addressCard;

    $('#pf').onsubmit = e => {
        e.preventDefault();
        if (!validate(e.target, {name: {req: 1}, phone: {phone: 1}})) return;
        go(() => api('PUT', 'profile', 0, formData(e.target)), 'Profile saved.', L.profile);
    };
    $('#af').onsubmit = e => {
        e.preventDefault();
        if (!validate(e.target, {label: {req: 1}, address: {req: 1}})) return;
        go(() => api('POST', 'addresses', 0, formData(e.target)), 'Address added.', L.profile);
    };
};

window.delAddr = id =>
    confirm('Delete address?') && go(() => api('DELETE', 'addresses', id), 'Address deleted.', L.profile);

window.editAddr = (id, button) => ask('Edit address', [
    {name: 'label',   label: 'Label',   value: button.dataset.label},
    {name: 'address', label: 'Address', value: button.dataset.address},
], values => go(() => api('PUT', 'addresses', id, values), 'Address updated.', L.profile));


/* ===========================================================================
 * 8. Driver tabs: Today / Upcoming / History
 * ======================================================================== */

/**
 * Builds a driver tab.
 *   mode    = '' (today + overdue), 'upcoming' or 'history'  (the API's ?a= value)
 *   actions = true to show the action buttons (false for the read-only history)
 */
const driverList = (mode, title, actions) => async () => {
    const orders = await api('GET', 'deliveries', 0, null, mode ? '&a=' + mode : '');

    const cols = [
        ['#',        r => r.id],
        ['When',     r => r.delivery_date + ' ' + r.delivery_time.slice(0, 5)],
        ['Customer', r => esc(r.customer) + '<br><a href="tel:' + esc(r.cphone) + '">' + esc(r.cphone) + '</a>'],
        ['Address',  r => withMapLink(r.address)],
        ['Items',    r => esc(r.items)],
    ];

    if (actions) {
        cols.push(['Contacted', r => r.contacted_at ? 'Yes' : 'No']);
        cols.push(['', r =>
            btn('Contacted', `dv(${r.id}, {action:'contact'}, 'Marked contacted.')`) +
            btn('+ Extra',   `dvExtra(${r.id})`) +
            btn('Delivered', `dvDone(${r.id})`, 'btn-aqua') +
            btn('Failed',    `dvFail(${r.id})`, 'btn-outline-danger')]);
    } else {
        cols.push(['Result', r => badge(r.status)]);
    }

    $('#view').innerHTML = (actions ? await weatherBanner() : '') + card(title, table(orders, cols));
};

L.deliveries = driverList('',         'Deliveries for today (and overdue)', true);
L.upcoming   = driverList('upcoming', 'Upcoming deliveries',                true);
L.history    = driverList('history',  'Delivery history',                   false);

// Send an action to the server, then reload whichever driver tab is open.
window.dv = (id, body, okMessage) => go(
    () => api('PUT', 'deliveries', id, body),
    okMessage,
    () => L[document.querySelector('[data-tab].active')?.dataset.tab || 'deliveries']()
);

window.dvExtra = id => ask('Additional gallons requested', [
    {name: 'qty', label: 'Extra gallons', type: 'number', value: 1, rules: {req: 1, min: 1}},
], v => dv(id, {action: 'extra', qty: v.qty}, 'Extra gallons added to the order.'), 'Add');

window.dvDone = id => ask('Complete delivery', [
    {name: 'delivered', label: 'Gallons delivered',      type: 'number',               rules: {req: 1, min: 0}},
    {name: 'returned',  label: 'Empty gallons returned', type: 'number', value: 0,     rules: {req: 1, min: 0}},
], v => dv(id, {action: 'complete', ...v}, 'Delivery completed.'), 'Complete');

window.dvFail = id => ask('Unsuccessful delivery', [
    {name: 'reason', label: 'Reason (e.g. customer not home)'},
], v => dv(id, {action: 'fail', reason: v.reason}, 'Marked unsuccessful. Admin can reschedule.'), 'Mark failed');


/* ===========================================================================
 * 9. Admin tabs
 * ======================================================================== */

// ----- Dashboard -----
L.dash = async () => {
    const report = await api('GET', 'reports');
    const c = report.cards;

    const stat = (label, value) => `
        <div class="col-6 col-md-3">
            <div class="card aqua-card stat-card p-3"><div class="stat">${value}</div>${label}</div>
        </div>`;

    $('#view').innerHTML = (await weatherBanner()) +
        `<div class="row g-3 mb-3">
            ${stat('👥 Customers', c.customers)}
            ${stat('🕒 Pending orders', c.pending)}
            ${stat('💰 Payments received', peso(c.paid))}
            ${stat('🚰 Gallons with customers', c.gallons_out)}
        </div>` +
        card('Deliveries by status', table(report.status, [
            ['Status', r => badge(r.status)],
            ['Orders', r => r.n],
        ])) +
        card('Sales (delivered orders, last 14 days)', table(report.sales, [
            ['Date',   r => r.day],
            ['Orders', r => r.orders],
            ['Sales',  r => peso(r.total)],
        ]));
};

// ----- All orders (replaces the customer's "My orders" tab for the admin) -----
if (MY_ROLE === 'admin') {
    L.orders = async () => {
        const [orders, drivers] = await Promise.all([
            api('GET', 'orders'),
            api('GET', 'users', 0, null, '&role=driver'),
        ]);
        window._activeDrivers = drivers.filter(d => d.status === 'active');   // used by assignOrder()

        $('#view').innerHTML = card('All orders', table(orders, [
            ['#',        r => r.id],
            ['Customer', r => esc(r.customer)],
            ['Address',  r => withMapLink(r.address)],
            ['Items',    r => esc(r.items)],
            ['When',     r => r.delivery_date + ' ' + r.delivery_time.slice(0, 5)],
            ['Total',    r => peso(r.total)],
            ['Status',   r => badge(r.status)],
            ['Driver',   r => esc(r.driver || '-')],
            ['',         r => ['delivered', 'cancelled'].includes(r.status)
                              ? ''
                              : btn(r.status === 'failed' ? 'Reschedule' : 'Assign',
                                    `assignOrder(${r.id}, '${r.delivery_date}')`, 'btn-aqua')
                                + btn('Cancel', `cancelOrder(${r.id})`, 'btn-outline-danger')],
        ]));
    };
}

window.assignOrder = (id, date) => ask('Assign delivery', [
    {name: 'driver_id', label: 'Driver',
     options: '<option value="">Select driver...</option>' + opts(_activeDrivers, 'id', 'name')},
    {name: 'delivery_date', label: 'Delivery date', type: 'date', value: date},
], values => go(() => api('PUT', 'orders', id, values), 'Order assigned.', L.orders), 'Assign');

// ----- Customers and Drivers (same table; drivers also get an "Add driver" form) -----
const people = role => async () => {
    const users = await api('GET', 'users', 0, null, '&role=' + role);

    const addDriverCard = role === 'driver'
        ? card('Add driver', `
            <form novalidate id="df" class="row g-2">
                <div class="col-md-3"><input class="form-control" name="name" placeholder="Name" required></div>
                <div class="col-md-3"><input class="form-control" name="email" type="email" placeholder="Email" required></div>
                <div class="col-md-2"><input class="form-control" name="phone" placeholder="Phone"></div>
                <div class="col-md-2"><input class="form-control" name="password" type="password" placeholder="Password (8+)" required></div>
                <div class="col-md-2"><button class="btn btn-aqua w-100">Add</button></div>
            </form>`)
        : '';

    const balanceCol = role === 'customer' ? [['Gallons held', r => r.balance]] : [];
    const toggleButton = r => {
        const next = r.status === 'active' ? 'inactive' : 'active';
        return btn(r.status === 'active' ? 'Deactivate' : 'Activate', `setUser(${r.id}, '${next}', '${role}')`);
    };

    $('#view').innerHTML = addDriverCard + card(
        role === 'driver' ? 'Drivers' : 'Customers and gallon balances',
        table(users, [
            ['Name',  r => esc(r.name)],
            ['Email', r => esc(r.email)],
            ['Phone', r => esc(r.phone)],
            ...balanceCol,
            ['Status', r => badge(r.status)],
            ['',       toggleButton],
        ])
    );

    if ($('#df')) {
        $('#df').onsubmit = e => {
            e.preventDefault();
            const rules = {name: {req: 1}, email: {req: 1, email: 1}, phone: {phone: 1}, password: {req: 1, len: 8}};
            if (!validate(e.target, rules)) return;
            go(() => api('POST', 'users', 0, formData(e.target)), 'Driver added.', L.drivers);
        };
    }
};
L.customers = people('customer');
L.drivers   = people('driver');

window.setUser = (id, status, role) =>
    go(() => api('PUT', 'users', id, {status}), 'User updated.', L[role + 's']);

// ----- SMS log -----
L.sms = async () => {
    const messages = await api('GET', 'sms');

    $('#view').innerHTML = card('SMS notifications',
        `<p class="text-muted small">Every notification is recorded here. Status <b>logged</b> = no Semaphore key set
         (message not sent); <b>sent</b>/<b>failed</b> = Semaphore result.</p>` +
        table(messages, [
            ['Date',     r => r.created_at],
            ['To',       r => esc(r.recipient)],
            ['Message',  r => esc(r.message)],
            ['Provider', r => r.provider],
            ['Status',   r => badge(r.status)],
        ]));
};

// ----- Prices -----
L.prices = async () => {
    const products = await api('GET', 'products');

    $('#view').innerHTML = card('Prices', table(products, [
        ['Product', r => esc(r.name)],
        ['Price',   r => peso(r.price)],
        ['',        r => btn('Change price', `setPrice(${r.id}, ${r.price})`)],
    ]));
};

window.setPrice = (id, current) => ask('Change price', [
    {name: 'price', label: 'New price (PHP)', type: 'number', value: current, rules: {req: 1, min: 1}},
], values => go(() => api('PUT', 'products', id, values), 'Price updated.', L.prices));

// ----- Gallon log (customer sees own, admin sees all) -----
L.gallons = async () => {
    const log = await api('GET', 'gallons');
    const balance = MY_ROLE === 'customer' ? (await api('GET', 'profile')).balance : null;

    const balanceCard = balance !== null
        ? card('Current balance', `<div class="stat">${balance} gallon(s)</div>`)
        : '';
    const customerCol = MY_ROLE === 'admin' ? [['Customer', r => esc(r.customer)]] : [];

    $('#view').innerHTML = balanceCard + card('Gallon transactions', table(log, [
        ['Date', r => r.created_at],
        ...customerCol,
        ['Order', r => '#' + r.order_id],
        ['Type',  r => r.type === 'delivered'
                       ? '<span class="badge b-assigned">delivered</span>'
                       : '<span class="badge b-delivered">returned</span>'],
        ['Gallons', r => r.qty],
    ]));
};


/* ===========================================================================
 * 10. Search filter, change password, tabs, start-up
 * ======================================================================== */

// Search box above long tables: hides the rows that do not match.
document.addEventListener('input', e => {
    if (!e.target.classList.contains('tfilter')) return;

    const query = e.target.value.toLowerCase();
    e.target.parentElement.querySelectorAll('tbody tr').forEach(row => {
        row.hidden = !row.textContent.toLowerCase().includes(query);
    });
});

// "Change password" button in the navbar
if ($('#pw')) {
    $('#pw').onclick = e => {
        e.preventDefault();
        ask('Change password', [
            {name: 'current', label: 'Current password', type: 'password'},
            {name: 'new',     label: 'New password (8+ characters)', type: 'password', rules: {req: 1, len: 8}},
        ], values => go(() => api('PUT', 'password', 0, values), 'Password changed.'), 'Change');
    };
}

// ----- Tabs -----
const tabs = [...document.querySelectorAll('[data-tab]')];

// Show one tab. COOKIE: the last opened tab is remembered for 30 days (aq_tab_<role>).
function open(tab) {
    document.cookie = `aq_tab_${MY_ROLE}=${tab};path=/;max-age=2592000;SameSite=Lax`;
    tabs.forEach(link => link.classList.toggle('active', link.dataset.tab === tab));
    say('');
    L[tab]().catch(error => say(error.message, false));
}

tabs.forEach(link => {
    link.onclick = e => {
        e.preventDefault();
        open(link.dataset.tab);
    };
});

// Start: open the remembered tab if it is valid for this role, otherwise the first tab.
const savedTab = (document.cookie.match(new RegExp('aq_tab_' + MY_ROLE + '=(\\w+)')) || [])[1];
if (tabs.length) {
    const valid = savedTab && L[savedTab] && tabs.some(link => link.dataset.tab === savedTab);
    open(valid ? savedTab : tabs[0].dataset.tab);
}
