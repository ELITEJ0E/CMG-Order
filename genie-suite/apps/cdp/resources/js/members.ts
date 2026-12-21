import { __ } from '@/i18n';
import type { AddressLabel, Channel, ConsentRequestVia, Gender, JoinSource, MalaysianState, MemberAddress, PushDeviceRow, WalletCopy } from '@/types/cdp';

// Labels for the codes the server sends. Call these during render, like __().

export function channelLabel(channel: Channel): string {
    return { sms: __('SMS'), email: __('Email'), whatsapp: __('WhatsApp'), push: __('Push') }[channel];
}

/** How a Member's request to stop marketing reached staff (HITL 10a), as the prototype's Source says it. */
export function requestViaLabel(via: ConsentRequestVia): string {
    return { outlet_call: __('Customer called the outlet'), hq_crm: __('HQ CRM request') }[via];
}

/**
 * A phone number as CDP hi-fi v1.0 writes it: a Malaysian mobile as "+6012-3456789", any other number with its
 * country code in front.
 */
export function formatPhone(phone: string): string {
    const digits = phone.replace(/\D/g, '');

    return /^601\d{8,9}$/.test(digits) ? `+${digits.slice(0, 4)}-${digits.slice(4)}` : `+${digits}`;
}

export function genderLabel(gender: Gender): string {
    return { female: __('Female'), male: __('Male'), other: __('Other') }[gender];
}

/** Every state, in the order a picker lists them: the states, then the federal territories. */
export const MALAYSIAN_STATES: MalaysianState[] = [
    'johor',
    'kedah',
    'kelantan',
    'melaka',
    'negeri_sembilan',
    'pahang',
    'penang',
    'perak',
    'perlis',
    'sabah',
    'sarawak',
    'selangor',
    'terengganu',
    'kuala_lumpur',
    'labuan',
    'putrajaya',
];

/** A state's name: proper nouns, so not translated. */
export function stateLabel(state: MalaysianState): string {
    const names: Record<MalaysianState, string> = {
        johor: 'Johor',
        kedah: 'Kedah',
        kelantan: 'Kelantan',
        melaka: 'Melaka',
        negeri_sembilan: 'Negeri Sembilan',
        pahang: 'Pahang',
        penang: 'Pulau Pinang',
        perak: 'Perak',
        perlis: 'Perlis',
        sabah: 'Sabah',
        sarawak: 'Sarawak',
        selangor: 'Selangor',
        terengganu: 'Terengganu',
        kuala_lumpur: 'Kuala Lumpur',
        labuan: 'Labuan',
        putrajaya: 'Putrajaya',
    };

    return names[state];
}

export function addressLabel(label: AddressLabel): string {
    return { home: __('Home'), work: __('Work'), other: __('Other') }[label];
}

/**
 * An address's lines as the prototype writes them (`formatAddress`): the street lines, the postcode and city, the state
 * unless the city is it (Kuala Lumpur), then the country.
 */
export function addressLines(address: MemberAddress): string[] {
    const state = stateLabel(address.state);

    return [address.line1, ...(address.line2 ? [address.line2] : []), `${address.postcode} ${address.city}`, ...(state === address.city ? [] : [state]), __('Malaysia')];
}

export function joinSourceLabel(source: JoinSource): string {
    return { pos: __('Signed up at POS'), mini_program: __('Signed up in the mini program'), app: __('Signed up in the app'), staff: __('Added by staff'), import: __('Imported from the previous system') }[source];
}

export function orderTypeLabel(type: string): string {
    const labels: Record<string, string> = { dine_in: __('Dine-in'), takeaway: __('Takeaway'), pickup: __('Pickup'), delivery: __('Delivery') };

    return labels[type] ?? type;
}

export function platformLabel(platform: PushDeviceRow['platform']): string {
    return { android: __('Android'), ios: __('iPhone') }[platform];
}

export function walletStatusLabel(status: WalletCopy['status']): string {
    return { held: __('Held'), paused: __('Paused'), used: __('Used'), expired: __('Expired') }[status];
}

/** Where an Offer Issue came from, when no Campaign or Automation can be linked. */
export function offerSourceLabel(source: NonNullable<WalletCopy['source']>): string {
    return { segment: __('Issued to a Segment'), campaign: __('A Campaign'), automation: __('An Automation'), reward: __('Exchanged for points'), test: __('A test send (counts in no figure)'), tier: __('A tier reward'), referral: __('A referral'), wallet: __('Direct to wallet'), promo_code: __('Collected with a promo code') }[source];
}

