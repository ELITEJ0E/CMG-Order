import { createServer } from 'node:http';
import { readFileSync } from 'node:fs';
import { networkInterfaces } from 'node:os';
import { createApp } from './src/app.js';
import { cdpClientFromEnv } from './src/cdp.js';
import { memberStore } from './src/members.js';
import { walletWallet } from './src/walletwallet.js';

const port = Number(process.env.PORT ?? 8003);
const apiKey = process.env.WALLETWALLET_API_KEY || null;

const app = createApp({
    menu: JSON.parse(readFileSync(new URL('./data/menu.json', import.meta.url), 'utf8')),
    store: memberStore(new URL('./data/members.json', import.meta.url).pathname),
    wallet: apiKey ? walletWallet({ apiKey }) : null,
    publicUrl: process.env.PUBLIC_URL || null,
    cdp: cdpClientFromEnv(),
    outletId: process.env.CDP_OUTLET_ID || 'HH-BANGSAR',
});

createServer(app).listen(port, '0.0.0.0', () => {
    const lan = Object.values(networkInterfaces())
        .flat()
        .find((net) => net.family === 'IPv4' && !net.internal)?.address;

    console.log(`Mini program on http://localhost:${port}${lan ? ` and http://${lan}:${port} (phones on this Wi-Fi)` : ''}`);
    console.log(`Staff page on /staff. Wallet cards: ${apiKey ? 'WalletWallet' : 'off (set WALLETWALLET_API_KEY in .env)'}`);
    console.log(`CDP demo on /demo, through ${process.env.CDP_URL ?? 'http://localhost:8002'}`);
});
