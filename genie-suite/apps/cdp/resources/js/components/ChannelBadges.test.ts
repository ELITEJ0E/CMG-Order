import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ChannelBadges from '@/components/ChannelBadges.vue';

describe('ChannelBadges', () => {
    it('names each channel in the order given', () => {
        const badges = mount(ChannelBadges, { props: { channels: ['whatsapp', 'sms', 'email', 'push'] } });

        expect(badges.findAll('[data-slot="badge"]').map((badge) => badge.text())).toEqual(['WhatsApp', 'SMS', 'Email', 'Push']);
        expect(badges.text()).not.toContain('None');
    });

    it('says None when the Member can be reached on no channel', () => {
        const badges = mount(ChannelBadges, { props: { channels: [] } });

        expect(badges.findAll('[data-slot="badge"]')).toHaveLength(0);
        expect(badges.text()).toBe('None');
    });
});
