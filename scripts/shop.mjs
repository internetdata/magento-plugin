// Buys from a Magento as its storefront does, by REST and by GraphQL, and checks what became of each order.
import assert from 'node:assert/strict';

const [base, mode] = process.argv.slice(2);

async function rest(method, path, body, { token, ip } = {}) {
    const res = await fetch(`${base}/rest/default/V1/${path}`, {
        method: method, body: body === undefined ? undefined : JSON.stringify(body),
        headers: { 'content-type': 'application/json', ...(token === undefined ? {} : { authorization: `Bearer ${token}` }), ...(ip === undefined ? {} : { 'x-forwarded-for': ip }) },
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
    const made = await rest('POST', 'products', { product: {
        sku: 'mug', name: 'Mug', price: 10, status: 1, visibility: 4, type_id: 'simple', attribute_set_id: 4, weight: 1,
        extension_attributes: { website_ids: [1], stock_item: { qty: 1000, is_in_stock: true } },
    } }, { token: admin });
    assert.equal(made.status, 200, JSON.stringify(made.body));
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
/** An order placed from an address, answered with its ID or the refusal's message. */
async function buy(ip, country = 'US', token) {
    const to = await address(country);
    const cart = (await rest('POST', 'guest-carts', undefined, { ip: ip })).body;
    await rest('POST', `guest-carts/${cart}/items`, { cartItem: { sku: 'mug', qty: 1, quote_id: cart } }, { ip: ip });
    const shipped = await rest('POST', `guest-carts/${cart}/shipping-information`, { addressInformation: { shipping_address: to, billing_address: to, shipping_carrier_code: 'flatrate', shipping_method_code: 'flatrate' } }, { ip: ip });
    assert.equal(shipped.status, 200, JSON.stringify(shipped.body));
    const paid = await rest('POST', `guest-carts/${cart}/payment-information`, { email: 'buyer@example.com', paymentMethod: { method: 'checkmo' }, billingAddress: to }, { ip: ip, token: token });
    return paid.status === 200 ? { id: Number(paid.body) } : { refused: paid.body.message };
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
    assert.equal((await buy('185.65.134.1')).refused, 'Your order can\'t be placed through a VPN, a proxy or Tor. Turn it off and try again.');
    assert.match((await buy('171.25.193.25')).refused, /VPN, a proxy or Tor/);
    assert.match(await buyByGraphql('185.65.134.1'), /through a VPN, a proxy or Tor/);
    assert.match(await buyByGraphql('8.8.8.8'), /"order_number":"\d+"/);
    const direct = await order((await buy('8.8.8.8')).id);
    assert.deepEqual([direct.state, notes(direct)], ['new', []]);
    // What a buyer wrote into X-Forwarded-For before the proxy's own entry counts for nothing.
    assert.match((await buy('8.8.8.8, 185.65.134.1')).refused, /VPN/);
    assert.ok((await buy('185.65.134.1, 8.8.8.8')).id > 0);
    // Cloudflare's edge in between, which the module knows.
    assert.match((await buy('185.65.134.1, 173.245.48.7')).refused, /VPN/);
    // A lookup that fails lets the order through, and an integration's orders have no buyer's address.
    assert.ok((await buy('45.33.32.9')).id > 0);
    assert.ok((await buy('185.65.134.1', 'US', admin)).id > 0);
    const made = await calls();
    assert.ok(made.every((call) => /^internetdata-magento\/\d+\.\d+\.\d+ internetdata-php\/\d/.test(call.agent)), made[0].agent);
    // Nothing of the buyer's, or of the order's, goes along.
    assert.deepEqual(made[0].headers, ['accept', 'authorization', 'content-type', 'host', 'user-agent']);
}
if (mode === 'rules') {
    // Refusing by a billing country that differs, by a country list, with a network never matched, and closed on failure.
    assert.equal((await buy('81.2.69.142', 'US')).refused, 'Ask us.');
    assert.ok((await buy('81.2.69.142', 'GB')).id > 0);
    assert.equal((await buy('171.25.193.25', 'SE')).refused, 'Ask us.');
    assert.ok((await buy('185.65.134.1', 'NL')).id > 0, 'AS39351 is never matched');
    assert.equal((await buy('45.33.32.9')).refused, 'Ask us.');
}
if (mode === 'hold') {
    const { id } = await buy('185.65.134.1');
    const held = await order(id);
    assert.deepEqual([held.state, held.status], ['holded', 'holded']);
    assert.ok(notes(held).includes('InternetData: placed through a VPN (mullvad), a hosting or cloud server, from NL, 31173 Services AB, 185.65.134.1.'), JSON.stringify(notes(held)));
    assert.ok(notes(held).includes('InternetData: held for review.'));
    assert.deepEqual(held.status_histories.map((history) => history.status), ['holded', 'pending']);
    // Released, it stays released through later saves.
    assert.equal((await rest('POST', `orders/${id}/unhold`, {}, { token: admin })).body, true);
    assert.equal((await order(id)).state, 'new');
    assert.equal(typeof (await rest('POST', `order/${id}/invoice`, { capture: true }, { token: admin })).body, 'string');
    assert.equal((await order(id)).state, 'processing');
    assert.equal((await order((await buy('8.8.8.8')).id)).state, 'new');
}
if (mode === 'note') {
    const noted = await order((await buy('171.25.193.25')).id);
    assert.deepEqual([noted.state, notes(noted)], ['new', ['InternetData: placed through Tor, from SE, Google LLC, 171.25.193.25.']]);
}
if (mode === 'off') {
    assert.ok((await buy('185.65.134.1')).id > 0);
    assert.equal((await calls()).length, 0);
}
console.log(`ok ${mode}`);
