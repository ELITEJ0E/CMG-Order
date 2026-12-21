/**
 * WalletWallet (https://walletwallet.dev/llms.txt) signs Apple passes with its own Pass Type ID and issues Google passes
 * from its own issuer, so neither an Apple Developer account nor a Google Wallet issuer account is needed. One PUT
 * updates both wallets: an APNs push makes iPhones pull the new pass, and Google's object is patched.
 */
export class WalletWalletError extends Error {
    constructor(status, message) {
        super(`WalletWallet ${status}: ${message}`);
        this.status = status;
    }
}

export function walletWallet({ apiKey, baseUrl = 'https://api.walletwallet.dev', fetch = globalThis.fetch }) {
    async function call(method, path, body) {
        const response = await fetch(`${baseUrl}${path}`, {
            method,
            headers: {
                Authorization: `Bearer ${apiKey}`,
                ...(body ? { 'Content-Type': 'application/json' } : {}),
            },
            body: body ? JSON.stringify(body) : undefined,
        });
        const payload = await response.json().catch(() => ({}));

        if (!response.ok) {
            throw new WalletWalletError(response.status, payload.message ?? payload.error ?? response.statusText);
        }

        return payload;
    }

    return {
        /** `{ serialNumber, shareUrl, googleSaveUrl, applePass }`; keep the serial to update the pass. */
        createPass: (body) => call('POST', '/api/passes', body),

        /** `{ serialNumber, notifiedDevices, unchanged }`. A Pro feature (a new account's 30-day trial includes it). */
        updatePass: (serial, body) => call('PUT', `/api/passes/${encodeURIComponent(serial)}`, body),
    };
}
