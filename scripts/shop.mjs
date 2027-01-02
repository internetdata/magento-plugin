// Buys from a Magento as its storefront does, by REST and by GraphQL, and checks what became of each order.
import assert from 'node:assert/strict';

const [base, mode] = process.argv.slice(2);

// What the store's own proxy says of an address, or, as an object, the headers of a buyer behind more than that.
const from = (ip) => (typeof ip === 'string' ? { 'x-forwarded-for': ip } : ip);
async function rest(method, path, body, { token, ip, api = 'default/V1' } = {}) {
    const res = await fetch(`${base}/rest/${api}/${path}`, {
        method: method, body: body === undefined ? undefined : JSON.stringify(body),
        headers: { 'content-type': 'application/json', ...(token && { authorization: `Bearer ${token}` }), ...from(ip) },
    });
    const text = await res.text();
    try {
        return { status: res.status, body: JSON.parse(text) };
    } catch {
        throw new Error(`${method} ${path}: ${res.status} ${text.slice(0, 600)}`);
    }
}
const admin = (await rest('POST', 'integration/admin/token', { username: 'admin', password: 'InternetData1' })).body;
assert.equal(typeof admin, 'string', JSON.stringify(admin));

if (mode === 'prepare') {
    for (const [sku, type] of [['mug', 'simple'], ['ebook', 'virtual']]) {
        const made = await rest('POST', 'products', { product: {
            sku: sku, name: sku, price: 10, status: 1, visibility: 4, type_id: type, attribute_set_id: 4, weight: 1,
            extension_attributes: { website_ids: [1], stock_item: { qty: 1000, is_in_stock: true } },
        } }, { token: admin });
        assert.equal(made.status, 200, JSON.stringify(made.body));
    }
    process.exit(0);
}

async function address(country) {
    // Some countries take no address without one of their regions.
    const region = (await rest('GET', `directory/countries/${country}`)).body.available_regions?.[0];
    return {
        firstname: 'Ada', lastname: 'Buyer', email: 'buyer@example.com', street: ['1 Main Street'], city: 'Town',
        postcode: '12345', telephone: '5550100', country_id: country,
        ...(region === undefined ? {} : { region_id: Number(region.id), region_code: region.code, region: region.name }),
    };
}
/** A guest's cart, up to the last step. */
async function fill(ip, { country = 'US', sku = 'mug' } = {}) {
    const to = await address(country);
    const cart = (await rest('POST', 'guest-carts', undefined, { ip: ip })).body;
    await rest('POST', `guest-carts/${cart}/items`, { cartItem: { sku: sku, qty: 1, quote_id: cart } }, { ip: ip });
    const shipping = {
        shipping_address: to, billing_address: to, shipping_carrier_code: 'flatrate', shipping_method_code: 'flatrate',
    };
    const [step, body] = sku === 'mug'
        ? ['shipping-information', { addressInformation: shipping }] : ['billing-address', { address: to }];
    const filled = await rest('POST', `guest-carts/${cart}/${step}`, body, { ip: ip });
    assert.equal(filled.status, 200, JSON.stringify(filled.body));
    return { cart: cart, to: to };
}
/** An order placed from an address, answered with its ID or the refusal's message. */
async function buy(ip, { token, pay = 'checkmo', ...what } = {}) {
    const { cart, to } = await fill(ip, what);
    const paid = await rest('POST', `guest-carts/${cart}/payment-information`, {
        email: 'buyer@example.com', paymentMethod: { method: pay }, billingAddress: to,
    }, { ip: ip, token: token });
    return paid.status === 200 ? { id: Number(paid.body) } : { refused: paid.body.message };
}
/** The same order through the asynchronous API, which answers 202 and leaves it to a queue worker, or the refusal's message. */
async function queue(ip, { token, api = 'default/async/V1', billed, unbilled = false, ...what } = {}) {
    const { cart, to } = await fill(ip, what);
    const billing = billed === undefined ? to : await address(billed);
    const order = { email: 'buyer@example.com', paymentMethod: { method: 'checkmo' }, ...(!unbilled && { billingAddress: billing }) };
    const sent = api.includes('/bulk/')
        ? await rest('POST', 'guest-carts/byCartId/payment-information', [{ cartId: cart, ...order }], { ip: ip, token: token, api: api })
        : await rest('POST', `guest-carts/${cart}/payment-information`, order, { ip: ip, token: token, api: api });
    return sent.status === 202 ? 'queued' : sent.body.message;
}
/** A signed-in customer's order through the asynchronous API, by each of the two calls that place one. */
async function queueAsCustomer(ip) {
    const email = `ada-${Date.now()}@example.com`;
    const made = await rest('POST', 'customers', { customer: { email: email, firstname: 'Ada', lastname: 'Buyer' }, password: 'InternetData1' });
    assert.equal(made.status, 200, JSON.stringify(made.body));
    const as = { ip: ip, token: (await rest('POST', 'integration/customer/token', { username: email, password: 'InternetData1' })).body };
    const cart = (await rest('POST', 'carts/mine', undefined, as)).body;
    const to = await address('US');
    await rest('POST', 'carts/mine/items', { cartItem: { sku: 'mug', qty: 1, quote_id: cart } }, as);
    const filled = await rest('POST', 'carts/mine/shipping-information', { addressInformation: {
        shipping_address: to, billing_address: to, shipping_carrier_code: 'flatrate', shipping_method_code: 'flatrate',
    } }, as);
    assert.equal(filled.status, 200, JSON.stringify(filled.body));
    const sent = [
        await rest('POST', 'carts/mine/payment-information', { paymentMethod: { method: 'checkmo' }, billingAddress: to }, { ...as, api: 'default/async/V1' }),
        await rest('PUT', 'carts/mine/order', { paymentMethod: { method: 'checkmo' } }, { ...as, api: 'default/async/V1' }),
    ];
    return sent.map((one) => (one.status === 202 ? 'queued' : one.body.message));
}
/** The test payment service's server, on a cloud network, calling the store back. */
async function callback(path) {
    const res = await fetch(`${base}/internetdata_test/callback/${path}`, { headers: from('185.65.134.1') });
    const text = await res.text();
    assert.equal(res.status, 200, text.slice(0, 600));
    return JSON.parse(text);
}
async function graphql(query, ip) {
    const res = await fetch(`${base}/graphql`, { method: 'POST', headers: { 'content-type': 'application/json', 'x-forwarded-for': ip }, body: JSON.stringify({ query: query }) });
    return res.json();
}
async function buyByGraphql(ip) {
    const cart = (await graphql('mutation { createEmptyCart }', ip)).data.createEmptyCart;
    const to = 'address: { firstname: "Ada", lastname: "Buyer", street: ["1 Main Street"], city: "Town", region: "NY", postcode: "12345", country_code: "US", telephone: "5550100" }';
    for (const step of [
        `addProductsToCart(cartId: "${cart}", cartItems: [{ sku: "mug", quantity: 1 }]) { user_errors { message } }`,
        `setGuestEmailOnCart(input: { cart_id: "${cart}", email: "buyer@example.com" }) { cart { email } }`,
        `setShippingAddressesOnCart(input: { cart_id: "${cart}", shipping_addresses: [{ ${to} }] }) { cart { email } }`,
        `setBillingAddressOnCart(input: { cart_id: "${cart}", billing_address: { ${to} } }) { cart { email } }`,
        `setShippingMethodsOnCart(input: { cart_id: "${cart}", shipping_methods: [{ carrier_code: "flatrate", method_code: "flatrate" }] }) { cart { email } }`,
        `setPaymentMethodOnCart(input: { cart_id: "${cart}", payment_method: { code: "checkmo" } }) { cart { email } }`,
    ]) {
        const answer = await graphql(`mutation { ${step} }`, ip);
        assert.equal(answer.errors, undefined, `${step}: ${JSON.stringify(answer.errors)}`);
    }
    const answer = await graphql(`mutation { placeOrder(input: { cart_id: "${cart}" }) { order { order_number } errors { message } } }`, ip);
    return JSON.stringify(answer);
}
const calls = async () => (await fetch(`http://stand-in:9001/${new URL(base).hostname}/calls`)).json();
const order = async (id) => (await rest('GET', `orders/${id}`, undefined, { token: admin })).body;
const notes = (one) => one.status_histories.map((history) => history.comment).filter(Boolean);

if (mode === 'refuse') {
    assert.match((await buy('85.255.232.1')).refused, /VPN, a proxy or Tor/);
    assert.equal((await buy('185.65.134.1')).refused, 'Your order can\'t be placed through a VPN, a proxy or Tor. Turn it off and try again.');
    assert.match((await buy('171.25.193.25')).refused, /VPN, a proxy or Tor/);
    assert.match(await buyByGraphql('185.65.134.1'), /through a VPN, a proxy or Tor/);
    assert.match(await buyByGraphql('8.8.8.8'), /"order_number":"\d+"/);
    const direct = await order((await buy('8.8.8.8')).id);
    assert.deepEqual([direct.state, notes(direct)], ['new', []]);
    // What a buyer wrote into X-Forwarded-For before the proxy's own entry counts for nothing.
    assert.match((await buy('8.8.8.8, 185.65.134.1')).refused, /VPN/);
    assert.ok((await buy('185.65.134.1, 8.8.8.8')).id > 0);
    // Behind Cloudflare's edge, that is what Cloudflare says in a header of its own.
    const edge = (forwarded, connecting) => ({ 'x-forwarded-for': `${forwarded}, 173.245.48.7`, 'cf-connecting-ip': connecting });
    assert.match((await buy(edge('8.8.8.8', '185.65.134.1'))).refused, /VPN/);
    assert.ok((await buy(edge('8.8.8.8', '8.8.8.8'))).id > 0);
    // A lookup that fails lets the order through, and an integration's orders have no buyer's address.
    assert.ok((await buy('45.33.32.9')).id > 0);
    assert.ok((await buy('185.65.134.1', { token: admin })).id > 0);
    // Nor has one that a payment service places once it's paid, which a refusal would lose.
    const { cart } = await fill('185.65.134.1');
    assert.equal((await rest('PUT', `guest-carts/${cart}/selected-payment-method`, { method: { method: 'checkmo' } })).status, 200);
    const placed = await order((await callback(`place?cart=${cart}`)).id);
    assert.deepEqual([placed.state, notes(placed)], ['new', []]);
    // An order left to a queue worker is refused as it is sent, however it is sent, and a store's code in the path that
    // isn't the cart's own changes nothing.
    for (const api of ['default/async/V1', 'all/async/V1', 'default/async/bulk/V1']) {
        assert.match(await queue('185.65.134.1', { api: api }), /VPN, a proxy or Tor/, api);
        assert.equal(await queue('8.8.8.8', { api: api }), 'queued', api);
    }
    assert.match((await queueAsCustomer('185.65.134.1')).join(), /^Your order.*VPN.*,Your order.*VPN/);
    assert.equal((await queueAsCustomer('8.8.8.8'))[0], 'queued');
    assert.equal(await queue('185.65.134.1', { token: admin }), 'queued');
    // A refused order takes nothing out of stock.
    const stock = async () => (await rest('GET', 'stockItems/mug', undefined, { token: admin })).body.qty;
    const had = await stock();
    assert.match((await buy('185.65.134.1')).refused, /VPN/);
    assert.equal(await stock(), had);
    const made = await calls();
    assert.ok(made.every((call) => /^internetdata-magento\/\d+\.\d+\.\d+ internetdata-php\/\d/.test(call.agent)), made[0].agent);
    // Nothing of the buyer's, or of the order's, goes along.
    assert.deepEqual(made[0].headers, ['accept', 'authorization', 'content-type', 'host', 'user-agent']);
}
if (mode === 'shared') {
    assert.ok((await buy('85.255.232.1')).id > 0);
    assert.match((await buy('81.2.69.161')).refused, /VPN, a proxy or Tor/);
    assert.ok((await buy('185.65.134.1')).id > 0);
}
if (mode === 'rules') {
    // Refusing by a billing country that differs, by a country list, with a network never matched, and closed on failure.
    assert.equal((await buy('81.2.69.142', { country: 'US' })).refused, 'Ask us.');
    assert.ok((await buy('81.2.69.142', { country: 'GB' })).id > 0);
    assert.equal((await buy('171.25.193.25', { country: 'SE' })).refused, 'Ask us.');
    assert.ok((await buy('185.65.134.1', { country: 'NL' })).id > 0, 'AS39351 is never matched');
    assert.equal((await buy('45.33.32.9')).refused, 'Ask us.');
    // A cart's order can be billed to another country than the cart, in the call that places it.
    assert.equal(await queue('81.2.69.142', { country: 'US' }), 'Ask us.');
    assert.equal(await queue('81.2.69.142', { country: 'US', billed: 'GB' }), 'queued');
    assert.equal(await queue('81.2.69.142', { country: 'GB', billed: 'US' }), 'Ask us.');
    // With none in the call, the cart's own could change before a queue worker places the order.
    assert.equal(await queue('81.2.69.142', { country: 'GB', unbilled: true }), 'An order sent this way has to name its billing address.');
}
if (mode === 'hold') {
    const { id } = await buy('185.65.134.1');
    const held = await order(id);
    assert.deepEqual([held.state, held.status], ['holded', 'holded']);
    assert.ok(notes(held).includes('InternetData: placed through a VPN (mullvad), from NL, 31173 Services AB, 185.65.134.1.'), JSON.stringify(notes(held)));
    assert.ok(notes(held).includes('InternetData: held for review.'));
    assert.deepEqual(held.status_histories.map((history) => history.status), ['holded', 'pending']);
    // One held as it was placed stays held too.
    await callback(`paid?order=${id}&captured=1&moves=1`);
    const moved = await order(id);
    assert.equal(moved.state, 'holded');
    assert.ok(notes(moved).includes('InternetData: still held for review. Use Unhold to release it.'), JSON.stringify(notes(moved)));
    // Released, it is where the module moved it, and stays released through later saves.
    assert.equal((await rest('POST', `orders/${id}/unhold`, {}, { token: admin })).body, true);
    const freed = await order(id);
    assert.deepEqual([freed.state, freed.status], ['processing', 'processing']);
    assert.equal(typeof (await rest('POST', `order/${id}/invoice`, { capture: true }, { token: admin })).body, 'string');
    assert.equal((await order(id)).state, 'processing');
    assert.equal((await order((await buy('8.8.8.8')).id)).state, 'new');
    // One left to a queue worker can't be held, so it is refused.
    assert.match(await queue('185.65.134.1'), /VPN, a proxy or Tor/);
    assert.equal(await queue('8.8.8.8'), 'queued');
    // One its buyer pays for afterwards stays open to the payment, and is held once that has come, before a virtual
    // product's order is complete.
    for (const [sku, waiting, released, moves] of [
        ['mug', 'new', 'processing', ''], ['ebook', 'pending_payment', 'complete', ''], ['mug', 'new', 'processing', '&moves=1'],
    ]) {
        const later = await buy('185.65.134.1', { sku: sku, pay: 'internetdata_test' });
        const open = await order(later.id);
        assert.deepEqual([open.state, notes(open).length], [waiting, 1], sku);
        const { number } = await callback(`paid?order=${later.id}${moves}`);
        assert.equal((await order(later.id)).state, 'holded', sku);
        // A payment module that moves it on in a request of its own, later, releases nothing.
        await callback(`paid?order=${later.id}&captured=1&moves=1`);
        assert.equal((await order(later.id)).state, 'holded', `${sku}, moved on`);
        // Payflow's buyer, back from paying, is sent to the success page and not told to pay again.
        const back = await fetch(`${base}/paypal/payflow/returnUrl?INVNUM=${number}&USER2=ours`, { headers: from('185.65.134.1') });
        const page = await back.text();
        assert.match(page, /goToSuccessPage = '1'/, page.slice(0, 1500));
        assert.match(page, /message: ''/);
        assert.equal((await order(later.id)).state, 'holded', `${sku}, seen by its buyer`);
        assert.equal((await rest('POST', `orders/${later.id}/unhold`, {}, { token: admin })).body, true);
        const done = await order(later.id);
        assert.deepEqual([done.state, done.total_due], [released, 0], sku);
    }
    // One refunded in full by the service is closed, with nothing left to review. A virtual one is not completed.
    for (const sku of ['mug', 'ebook']) {
        const back = await buy('185.65.134.1', { sku: sku, pay: 'internetdata_test' });
        await callback(`paid?order=${back.id}`);
        assert.equal((await order(back.id)).state, 'holded', sku);
        await callback(`paid?order=${back.id}&captured=1&refunded=1`);
        const closed = await order(back.id);
        assert.deepEqual([closed.state, closed.status], ['closed', 'closed'], `${sku}, refunded`);
    }
}
if (mode === 'note') {
    const noted = await order((await buy('171.25.193.25')).id);
    assert.deepEqual([noted.state, notes(noted)], ['new', ['InternetData: placed through Tor, from SE, Google LLC, 171.25.193.25.']]);
    assert.equal(await queue('171.25.193.25'), 'queued');
}
if (mode === 'off') {
    assert.ok((await buy('185.65.134.1')).id > 0);
    assert.equal((await calls()).length, 0);
}
console.log(`ok ${mode}`);
