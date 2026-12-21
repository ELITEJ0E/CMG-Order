<script setup lang="ts">
import { Button } from '@genie/ui/components/button';
import {
    Dialog,
    DialogDescription,
    DialogOverlay,
    DialogTitle,
} from '@genie/ui/components/dialog';
import { Input } from '@genie/ui/components/input';
import { Spinner } from '@genie/ui/components/spinner';
import { cn } from '@genie/ui/lib/utils';
import { Link, useForm } from '@inertiajs/vue3';
import { IconLanguage, IconLock, IconUser, IconX } from '@tabler/icons-vue';
import { DialogContent, DialogPortal } from 'reka-ui';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';
import InputError from '@/components/InputError.vue';
import { __ } from '@/i18n';
import LocaleSwitch from '@/i18n/LocaleSwitch.vue';
import { request as forgotPassword } from '@/routes/password';
import { update as updatePassword } from '@/routes/user-password';
import { update as updateProfile } from '@/routes/user-profile-information';

export type SettingsSection = 'profile' | 'password' | 'language';

/**
 * The settings dialog, opened from the person menu. Language is there for
 * everyone; Profile and Change password only for a local account, since a
 * Keycloak account is managed in Keycloak ("Manage account").
 */
const props = withDefaults(
    defineProps<{
        open: boolean;
        user: {
            name: string;
            email?: string | null;
            tenantName?: string | null;
            role?: string | null;
        };
        section?: SettingsSection;
        /** Signed in with a local account (GENIE_AUTH_MODE=local). */
        localAccount?: boolean;
    }>(),
    {
        section: 'profile',
        localAccount: false,
    },
);

const emit = defineEmits<{
    'update:open': [boolean];
    'update:section': [SettingsSection];
}>();

const sections = computed(() => [
    ...(props.localAccount
        ? [
              { id: 'profile' as const, label: 'Profile', icon: IconUser },
              {
                  id: 'password' as const,
                  label: 'Change password',
                  icon: IconLock,
              },
          ]
        : []),
    { id: 'language' as const, label: __('Language'), icon: IconLanguage },
]);

const profileForm = useForm({
    name: props.user.name,
    email: props.user.email ?? '',
});

const passwordForm = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

watch(
    () => props.open,
    (open) => {
        if (!open) {
            return;
        }

        profileForm.name = props.user.name;
        profileForm.email = props.user.email ?? '';
        profileForm.clearErrors();
        passwordForm.reset();
        passwordForm.clearErrors();
        emit('update:section', sections.value[0].id);
    },
);

function setSection(section: SettingsSection) {
    emit('update:section', section);
}

function close() {
    emit('update:open', false);
}

function saveProfile() {
    profileForm
        .transform((data) => ({
            name: data.name,
            email: props.user.email ?? data.email,
        }))
        .put(updateProfile.url(), {
            preserveScroll: true,
            errorBag: 'updateProfileInformation',
            onSuccess: () => toast.success('Profile saved'),
        });
}

function savePassword() {
    passwordForm.put(updatePassword.url(), {
        preserveScroll: true,
        errorBag: 'updatePassword',
        onSuccess: () => {
            passwordForm.reset();
            toast.success('Password updated');
        },
    });
}

const inputClass =
    'h-auto w-[320px] max-w-[52%] rounded-xl border-[var(--line)] px-4 py-3 text-[15px] shadow-none focus-visible:border-primary focus-visible:ring-[3px] focus-visible:ring-[var(--fp-on-bg)]';
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogPortal>
            <DialogOverlay
                data-dashboard-overlay
                class="fixed inset-0 z-50 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0"
            />
            <DialogContent
                data-dashboard-modal
                :class="
                    cn(
                        'data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95',
                        'duration-base fixed top-1/2 left-1/2 z-50 flex h-[640px] max-h-[88vh] w-[940px] max-w-[94vw] -translate-x-1/2 -translate-y-1/2 overflow-hidden rounded-2xl border-0 bg-background p-0 shadow-2xl outline-none',
                    )
                "
            >
                <DialogTitle class="sr-only">{{ __('Settings') }}</DialogTitle>
                <DialogDescription class="sr-only">
                    {{ __('Your settings for this dashboard.') }}
                </DialogDescription>

                <aside
                    class="flex w-[250px] shrink-0 flex-col overflow-y-auto border-r border-[var(--line)] bg-(--fp-hover-bg) px-3 py-5"
                >
                    <p
                        class="px-3 pt-2 pb-3 text-[13px] font-bold text-muted-foreground"
                    >
                        {{ __('Settings') }}
                    </p>
                    <button
                        v-for="item in sections"
                        :key="item.id"
                        type="button"
                        :class="
                            cn(
                                'mb-0.5 flex items-center gap-[11px] rounded-xl px-3 py-3 text-[15px] font-semibold text-text-secondary',
                                section === item.id
                                    ? 'bg-[#dde4f4] font-bold text-foreground'
                                    : 'hover:bg-[#e8ecf8]',
                            )
                        "
                        :aria-current="section === item.id ? 'page' : undefined"
                        @click="setSection(item.id)"
                    >
                        <component
                            :is="item.icon"
                            class="size-[18px] shrink-0"
                            :class="
                                section === item.id
                                    ? 'text-foreground'
                                    : 'text-muted-foreground'
                            "
                        />
                        {{ item.label }}
                    </button>
                </aside>

                <div class="relative min-w-0 flex-1 overflow-y-auto px-9 py-7">
                    <button
                        type="button"
                        class="absolute top-5 right-[22px] rounded-lg px-2 py-1 text-[24px] leading-none text-muted-foreground hover:bg-(--accent-soft) hover:text-foreground"
                        aria-label="Close"
                        @click="close"
                    >
                        <IconX class="size-5" stroke-width="1.75" />
                    </button>

                    <section v-if="localAccount" v-show="section === 'profile'">
                        <h2 class="m-0 text-[24px] font-extrabold">Profile</h2>
                        <p class="mt-1 mb-2.5 text-sm text-muted-foreground">
                            This is how you appear across the Genie dashboard.
                        </p>

                        <form @submit.prevent="saveProfile">
                            <div
                                class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                            >
                                <label
                                    for="settings-name"
                                    class="text-[16px] font-semibold"
                                    >Full name</label
                                >
                                <Input
                                    id="settings-name"
                                    v-model="profileForm.name"
                                    name="name"
                                    autocomplete="name"
                                    :class="inputClass"
                                />
                            </div>
                            <div
                                class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                            >
                                <div class="text-[16px] font-semibold">
                                    Email address
                                </div>
                                <div
                                    class="text-[15px] font-semibold text-muted-foreground"
                                >
                                    {{ user.email }}
                                </div>
                            </div>
                            <div
                                class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                            >
                                <div class="text-[16px] font-semibold">
                                    Role
                                </div>
                                <div
                                    class="text-[15px] font-semibold text-muted-foreground"
                                >
                                    {{ user.role ?? 'CEO' }}
                                </div>
                            </div>
                            <div
                                v-if="user.tenantName"
                                class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                            >
                                <div class="text-[16px] font-semibold">
                                    Workspace
                                </div>
                                <div
                                    class="text-[15px] font-semibold text-muted-foreground"
                                >
                                    {{ user.tenantName }}
                                </div>
                            </div>

                            <InputError
                                class="mt-4"
                                :message="profileForm.errors.name"
                            />

                            <div class="mt-[26px] flex justify-end">
                                <Button
                                    type="submit"
                                    class="h-auto rounded-lg px-4 py-3 text-sm font-bold hover:bg-brand-hover"
                                    :disabled="profileForm.processing"
                                >
                                    <Spinner v-if="profileForm.processing" />
                                    Save changes
                                </Button>
                            </div>
                        </form>
                    </section>

                    <section
                        v-if="localAccount"
                        v-show="section === 'password'"
                    >
                        <h2 class="m-0 text-[24px] font-extrabold">
                            Change password
                        </h2>
                        <p class="mt-1 mb-2.5 text-sm text-muted-foreground">
                            Enter your current password and a new one.
                        </p>

                        <form @submit.prevent="savePassword">
                            <div
                                class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                            >
                                <label
                                    for="settings-current-password"
                                    class="text-[16px] font-semibold"
                                    >Current password</label
                                >
                                <Input
                                    id="settings-current-password"
                                    v-model="passwordForm.current_password"
                                    type="password"
                                    name="current_password"
                                    autocomplete="current-password"
                                    placeholder="Your current password"
                                    :class="inputClass"
                                />
                            </div>
                            <div
                                class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                            >
                                <label
                                    for="settings-new-password"
                                    class="text-[16px] font-semibold"
                                    >New password</label
                                >
                                <Input
                                    id="settings-new-password"
                                    v-model="passwordForm.password"
                                    type="password"
                                    name="password"
                                    autocomplete="new-password"
                                    placeholder="At least 8 characters"
                                    :class="inputClass"
                                />
                            </div>
                            <div
                                class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                            >
                                <label
                                    for="settings-confirm-password"
                                    class="text-[16px] font-semibold"
                                    >Confirm new password</label
                                >
                                <Input
                                    id="settings-confirm-password"
                                    v-model="passwordForm.password_confirmation"
                                    type="password"
                                    name="password_confirmation"
                                    autocomplete="new-password"
                                    placeholder="Re-enter new password"
                                    :class="inputClass"
                                />
                            </div>

                            <InputError
                                class="mt-4"
                                :message="
                                    passwordForm.errors.current_password ||
                                    passwordForm.errors.password ||
                                    passwordForm.errors.password_confirmation
                                "
                            />

                            <p class="mt-4">
                                <Link
                                    :href="forgotPassword()"
                                    class="text-sm font-bold text-primary hover:underline"
                                >
                                    Forgot your current password?
                                </Link>
                            </p>

                            <div class="mt-[26px] flex justify-end">
                                <Button
                                    type="submit"
                                    class="h-auto rounded-lg px-4 py-3 text-sm font-bold hover:bg-brand-hover"
                                    :disabled="passwordForm.processing"
                                >
                                    <Spinner v-if="passwordForm.processing" />
                                    Continue
                                </Button>
                            </div>
                        </form>
                    </section>

                    <section v-show="section === 'language'">
                        <h2 class="m-0 text-[24px] font-extrabold">
                            {{ __('Language') }}
                        </h2>
                        <p class="mt-1 mb-2.5 text-sm text-muted-foreground">
                            {{
                                __(
                                    'Choose the language the dashboard is shown in.',
                                )
                            }}
                        </p>

                        <div
                            class="flex items-center justify-between gap-6 border-b border-[var(--line2)] py-5"
                        >
                            <div class="text-[16px] font-semibold">
                                {{ __('Display language') }}
                            </div>
                            <LocaleSwitch />
                        </div>
                    </section>
                </div>
            </DialogContent>
        </DialogPortal>
    </Dialog>
</template>
