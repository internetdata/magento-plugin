// The InternetData API, on 9001, at a path of its own for each Magento that asks it, by the Magento's host.
import { createServer } from 'node:http';

const signals = ['vpn', 'tor', 'relay', 'anycast', 'resproxy', 'dcproxy', 'mobproxy', 'ispproxy', 'pubproxy', 'hosting', 'cdn', 'bot', 'carrier', 'satellite', 'ssh', 'smtp', 'web', 'dns_resolver', 'bittorrent', 'place', 'bogon'];
const location = (country) => ({ continent: 'EU', continent_name: 'Europe', country: country, country_name: country, timezone: 'UTC', currency_code: 'EUR', currency_name: 'Euro', currency_symbol: 'E', flag_emoji: '', flag_unicode: '' });
const basic = (ip, country) => ({ ip: ip, is_bogon: false, is_tor: false, is_relay: false, is_anycast: false, location: location(country), tor: {}, relay: {}, asn: { asn: 15169, name: 'Google LLC', domain: 'google.com', prefix: '8.8.8.0/24', country: 'US', rpki_status: 'valid' }, hostname: '', cap_reached: false });
const answers = {
    '185.65.134.1': { ...basic('185.65.134.1', 'NL'), is_vpn: true, is_hosting: true, vpn: { provider: 'mullvad', provider_name: 'Mullvad', last_seen: '2026-12-23' }, asn: { asn: 39351, name: '31173 Services AB', domain: '31173.se', prefix: '185.65.134.0/24', country: 'SE', rpki_status: 'valid', type: 'hosting' } },
    '171.25.193.25': { ...basic('171.25.193.25', 'SE'), is_tor: true, tor: { confidence: 'high', last_seen: '2026-12-23' } },
    '8.8.8.8': { ...basic('8.8.8.8', 'US'), is_vpn: false, is_hosting: false, vpn: {} },
    '81.2.69.142': { ...basic('81.2.69.142', 'GB'), is_vpn: false, is_hosting: false, vpn: {} },
    '85.255.232.1': { ...basic('85.255.232.1', 'GB'), is_resproxy: true, is_carrier: true },
    '81.2.69.161': { ...basic('81.2.69.161', 'GB'), is_resproxy: true, is_carrier: false },
};
const calls = [];

createServer((req, res) => {
    const [host, ip] = req.url.slice(1).split('/').map(decodeURIComponent);
    if (ip === 'calls') {
        res.end(JSON.stringify(calls.filter((call) => call.host === host)));
        return;
    }
    calls.push({ host: host, ip: ip, agent: req.headers['user-agent'], headers: Object.keys(req.headers).sort() });
    const send = (status, body) => res.writeHead(status, { 'content-type': 'application/json' }).end(JSON.stringify(body));
    if (req.headers.authorization !== 'Bearer test-key') {
        send(401, { error: 'unknown key' });
    } else if (answers[ip] === undefined) {
        send(500, { error: 'no answer just now' });
    } else {
        send(200, answers[ip]);
    }
}).listen(9001);
