/**
 * The CDP's rule (apps/cdp/app/Members/MalaysianPhone.php): keep the digits, a leading 0 becomes 60, and a Member's
 * phone must be a Malaysian mobile (601 and 8 or 9 more digits). `012-345 6789` gives `60123456789`; else null.
 */
export function malaysianMobile(phone) {
    const digits = String(phone ?? '').replace(/\D/g, '');
    const normalized = digits.startsWith('0') ? `60${digits.slice(1)}` : digits;

    return /^601\d{8,9}$/.test(normalized) ? normalized : null;
}

/** `60123456789` shown to staff as `+60 12-*** 6789`. */
export function maskedPhone(digits) {
    return `+60 ${digits.slice(2, 4)}-*** ${digits.slice(-4)}`;
}
