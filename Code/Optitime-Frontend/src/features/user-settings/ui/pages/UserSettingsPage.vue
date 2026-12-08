<template>
  <AppShell :page-title="t('routes.userSettings')">
    <template #default="{ user, handleLogout }">
      <div ref="rootEl" class="us">
        <!-- Identity -->
        <header class="idc">
          <div class="idc__cover" aria-hidden="true">
            <span class="idc__orb idc__orb--a"></span>
            <span class="idc__orb idc__orb--b"></span>
            <span class="idc__orb idc__orb--c"></span>
            <span class="idc__mesh"></span>
          </div>

          <div class="idc__body">
            <div class="idc__avatar">
              <transition name="avatar" mode="out-in">
                <img
                  v-if="draftProfile.avatar_url"
                  :key="avatarKey"
                  :src="draftProfile.avatar_url"
                  alt=""
                />
                <span v-else :key="`i${avatarKey}`">{{ initial(user) }}</span>
              </transition>
            </div>

            <div class="idc__text">
              <h1 class="idc__name">{{ draftProfile.name || user?.name }}</h1>
              <p class="idc__mail">
                <span dir="ltr">{{ draftProfile.email || user?.email }}</span>
              </p>
              <div class="idc__chips">
                <span class="chip chip--role">
                  <i class="bi bi-shield-check" aria-hidden="true"></i>
                  {{ roleLabel }}
                </span>
                <span v-if="memberSince" class="chip">
                  <i class="bi bi-calendar3" aria-hidden="true"></i>
                  {{ t('pages.userSettings.identity.memberSince') }} {{ memberSince }}
                </span>
              </div>
            </div>

            <button
              type="button"
              class="idc__status"
              :class="{ 'is-pending': isDirty }"
              :disabled="!isDirty"
              @click="goToFirstDirty"
            >
              <transition name="swap" mode="out-in">
                <span :key="isDirty ? 'pending' : 'clean'" class="idc__status-text">
                  <span class="idc__status-dot" aria-hidden="true"></span>
                  {{
                    isDirty
                      ? t('pages.userSettings.save.pending')
                      : t('pages.userSettings.save.saved')
                  }}
                </span>
              </transition>
            </button>
          </div>
        </header>

        <div class="us__body">
          <!-- Section strip for narrow screens; on desktop the sidebar lists the sections. -->
          <nav class="nav" :aria-label="t('pages.userSettings.navLabel')">
            <div class="nav__list">
              <a
                v-for="(section, index) in sections"
                :key="section.key"
                class="nav__item"
                :class="{ 'is-active': active === section.key }"
                :href="`#us-${section.key}`"
                :style="{ '--i': index }"
                :aria-current="active === section.key ? 'location' : undefined"
                @click.prevent="goTo(section.key)"
              >
                <i :class="section.icon" aria-hidden="true"></i>
                <span class="nav__label">{{ t(`pages.userSettings.nav.${section.key}`) }}</span>
                <transition name="badge">
                  <span
                    v-if="dirtyBySection[section.key]"
                    class="nav__dot"
                    aria-hidden="true"
                  ></span>
                </transition>
              </a>
            </div>
          </nav>

          <div class="cards">
            <!-- Profile -->
            <SettingsCard
              anchor="us-profile"
              data-reveal
              :description="t('pages.userSettings.sections.profile.subtitle')"
              :dirty="profileDirty"
              icon="bi bi-person-vcard"
              :note="t('pages.userSettings.footer.profileNote')"
              :revealed="revealed.has('profile')"
              :save-disabled="nameInvalid || emailInvalid"
              :saved="savedCard === 'profile'"
              :saving="savingCard === 'profile'"
              :style="{ '--reveal-delay': `${revealDelay.profile ?? 0}ms` }"
              :title="t('pages.userSettings.sections.profile.title')"
              @discard="discard('profile')"
              @save="saveCard('profile')"
            >
              <SettingsRow
                class="photo-row"
                :class="{ 'is-dragging': dragging }"
                :hint="t('pages.userSettings.profile.avatarHint')"
                :index="0"
                :label="t('pages.userSettings.profile.avatar')"
                @dragenter.prevent="onDragEnter"
                @dragleave="onDragLeave"
                @dragover.prevent
                @drop.prevent="dropAvatar"
              >
                <div class="photo">
                  <span class="photo__preview">
                    <img v-if="draftProfile.avatar_url" :src="draftProfile.avatar_url" alt="" />
                    <span v-else>{{ initial(user) }}</span>
                    <span class="photo__drop" aria-hidden="true">
                      <i class="bi bi-cloud-arrow-down"></i>
                    </span>
                  </span>
                  <div class="photo__side">
                    <div class="photo__actions">
                      <AppActionButton
                        :disabled="!canUpdateProfile"
                        icon="bi bi-upload"
                        tag="label"
                      >
                        {{ t('pages.userSettings.identity.changeAvatar') }}
                        <input
                          accept="image/png,image/jpeg,image/webp,image/svg+xml"
                          class="photo__file"
                          :disabled="!canUpdateProfile"
                          type="file"
                          @change="pickAvatar"
                        />
                      </AppActionButton>
                      <AppActionButton
                        v-if="draftProfile.avatar_url"
                        :disabled="!canUpdateProfile"
                        icon="bi bi-trash3"
                        variant="quiet"
                        @click="draftProfile.avatar_url = ''"
                      >
                        {{ t('pages.userSettings.profile.avatarClear') }}
                      </AppActionButton>
                    </div>
                    <span class="photo__formats">{{
                      t('pages.userSettings.profile.avatarAccepted')
                    }}</span>
                  </div>
                </div>
              </SettingsRow>

              <SettingsRow
                for-id="us-name"
                :hint="t('pages.userSettings.profile.nameHint')"
                :index="1"
                :label="t('pages.userSettings.profile.name')"
              >
                <SettingsInput
                  v-model="draftProfile.name"
                  autocomplete="name"
                  :disabled="!canUpdateProfile"
                  icon="bi bi-person"
                  input-id="us-name"
                  :invalid="nameInvalid"
                  :placeholder="t('pages.userSettings.profile.namePlaceholder')"
                />
              </SettingsRow>

              <SettingsRow
                for-id="us-email"
                :hint="t('pages.userSettings.profile.emailHint')"
                :index="2"
                :label="t('pages.userSettings.profile.email')"
              >
                <SettingsInput
                  v-model="draftProfile.email"
                  autocomplete="email"
                  :disabled="!canUpdateProfile"
                  icon="bi bi-envelope"
                  input-id="us-email"
                  :invalid="emailInvalid"
                  :placeholder="t('pages.userSettings.profile.emailPlaceholder')"
                  type="email"
                />
              </SettingsRow>
            </SettingsCard>

            <!-- Security -->
            <SettingsCard
              anchor="us-security"
              data-reveal
              :description="t('pages.userSettings.sections.security.subtitle')"
              icon="bi bi-shield-lock"
              :note="passwordNote"
              :revealed="revealed.has('security')"
              :saved="savedCard === 'security'"
              :saved-label="t('pages.userSettings.toasts.passwordUpdated')"
              :style="{ '--reveal-delay': `${revealDelay.security ?? 0}ms` }"
              :title="t('pages.userSettings.sections.security.title')"
            >
              <SettingsRow
                for-id="us-current"
                :hint="t('pages.userSettings.security.currentHint')"
                :index="0"
                :label="t('pages.userSettings.security.currentPassword')"
              >
                <SettingsInput
                  v-model="draftSecurity.currentPassword"
                  autocomplete="current-password"
                  :disabled="!canUpdateSecurity"
                  icon="bi bi-key"
                  input-id="us-current"
                  revealable
                  type="password"
                />
              </SettingsRow>

              <SettingsRow
                for-id="us-new"
                :hint="t('pages.userSettings.security.newHint')"
                :index="1"
                :label="t('pages.userSettings.security.newPassword')"
              >
                <SettingsInput
                  v-model="draftSecurity.newPassword"
                  autocomplete="new-password"
                  :disabled="!canUpdateSecurity"
                  icon="bi bi-lock"
                  input-id="us-new"
                  revealable
                  type="password"
                />
                <PasswordStrength :password="draftSecurity.newPassword" />
                <PasswordRules class="rules-list" :value="draftSecurity.newPassword" />
              </SettingsRow>

              <SettingsRow
                for-id="us-confirm"
                :hint="t('pages.userSettings.security.confirmHint')"
                :index="2"
                :label="t('pages.userSettings.security.confirmPassword')"
              >
                <SettingsInput
                  v-model="draftSecurity.confirmPassword"
                  autocomplete="new-password"
                  described-by="us-confirm-status"
                  :disabled="!canUpdateSecurity"
                  icon="bi bi-shield-check"
                  input-id="us-confirm"
                  :invalid="confirmMismatch"
                  type="password"
                />
                <transition name="hint">
                  <p
                    v-if="draftSecurity.confirmPassword"
                    id="us-confirm-status"
                    class="match"
                    :class="{ 'is-ok': passwordsMatch }"
                  >
                    <i
                      :class="passwordsMatch ? 'bi bi-check-circle-fill' : 'bi bi-x-circle-fill'"
                      aria-hidden="true"
                    ></i>
                    {{
                      passwordsMatch
                        ? t('pages.userSettings.strength.match')
                        : t('pages.userSettings.strength.mismatch')
                    }}
                  </p>
                </transition>
              </SettingsRow>

              <template #actions>
                <AppActionButton
                  :disabled="!canSubmitPassword"
                  icon="bi bi-lock-fill"
                  :loading="updatingPassword"
                  variant="primary"
                  @click="submitPassword"
                >
                  {{ t('pages.userSettings.actions.updatePassword') }}
                </AppActionButton>
              </template>
            </SettingsCard>

            <!-- Two-factor sign-in -->
            <TwoFactorCard
              :revealed="revealed.has('twoFactor')"
              :reveal-delay="revealDelay.twoFactor ?? 0"
            />

            <!-- Signed-in devices -->
            <SessionsCard
              :revealed="revealed.has('sessions')"
              :reveal-delay="revealDelay.sessions ?? 0"
            />

            <!-- Notifications -->
            <SettingsCard
              anchor="us-notifications"
              data-reveal
              :description="t('pages.userSettings.sections.notifications.subtitle')"
              :dirty="notificationsDirty"
              icon="bi bi-bell"
              :note="t('pages.userSettings.footer.notificationsNote')"
              :revealed="revealed.has('notifications')"
              :saved="savedCard === 'notifications'"
              :saving="savingCard === 'notifications'"
              :style="{ '--reveal-delay': `${revealDelay.notifications ?? 0}ms` }"
              :title="t('pages.userSettings.sections.notifications.title')"
              @discard="discard('notifications')"
              @save="saveCard('notifications')"
            >
              <SettingsRow
                v-for="(row, index) in notificationRows"
                :key="row"
                align="inline"
                :hint="t(`pages.userSettings.notifications.${row}Hint`)"
                :index="index"
                :label="t(`pages.userSettings.notifications.${row}`)"
              >
                <SettingsSwitch
                  :disabled="!canUpdateNotifications"
                  :label="t(`pages.userSettings.notifications.${row}`)"
                  :loading="!ready"
                  :model-value="draftNotifications?.[row] ?? false"
                  @update:model-value="setNotification(row, $event)"
                />
              </SettingsRow>
            </SettingsCard>

            <!-- Appearance -->
            <SettingsCard
              anchor="us-appearance"
              data-reveal
              :description="t('pages.userSettings.appearance.subtitle')"
              icon="bi bi-palette2"
              :note="t('pages.userSettings.appearance.deviceOnly')"
              note-icon="bi bi-laptop"
              :revealed="revealed.has('appearance')"
              :style="{ '--reveal-delay': `${revealDelay.appearance ?? 0}ms` }"
              :title="t('pages.userSettings.appearance.title')"
            >
              <SettingsRow
                align="end"
                :hint="t('pages.userSettings.appearance.languageHint')"
                :index="0"
                :label="t('pages.userSettings.appearance.language')"
              >
                <SettingsSegmented
                  :label="t('pages.userSettings.appearance.language')"
                  :model-value="uiStore.locale"
                  :options="localeOptions"
                  @update:model-value="uiStore.setLocale($event)"
                />
              </SettingsRow>

              <SettingsRow
                align="end"
                :hint="t('pages.userSettings.appearance.motionHint')"
                :index="1"
                :label="t('pages.userSettings.appearance.motion')"
              >
                <SettingsSegmented
                  :label="t('pages.userSettings.appearance.motion')"
                  :model-value="uiStore.motion"
                  :options="motionOptions"
                  @update:model-value="uiStore.setMotion($event)"
                />
              </SettingsRow>

              <SettingsRow
                align="inline"
                :hint="t('pages.userSettings.appearance.sidebarHint')"
                :index="2"
                :label="t('pages.userSettings.appearance.sidebar')"
              >
                <SettingsSwitch
                  :label="t('pages.userSettings.appearance.sidebar')"
                  :model-value="uiStore.isSidebarCollapsed"
                  @update:model-value="uiStore.setSidebarCollapsed($event)"
                />
              </SettingsRow>
            </SettingsCard>

            <!-- Advanced -->
            <SettingsCard
              anchor="us-advanced"
              data-reveal
              :description="t('pages.userSettings.sections.advanced.subtitle')"
              icon="bi bi-sliders2"
              :note="t('pages.userSettings.footer.advancedNote')"
              note-icon="bi bi-lightning-charge"
              :revealed="revealed.has('advanced')"
              :style="{ '--reveal-delay': `${revealDelay.advanced ?? 0}ms` }"
              :title="t('pages.userSettings.sections.advanced.title')"
            >
              <SettingsRow
                v-if="canCreateBackup"
                align="end"
                :hint="t('pages.userSettings.backup.note')"
                :index="0"
                :label="t('pages.userSettings.sections.backup.title')"
              >
                <RouterLink v-slot="{ navigate }" custom :to="{ name: 'system-backups' }">
                  <AppActionButton icon="bi bi-cloud-arrow-up" @click="navigate">
                    {{ t('pages.userSettings.actions.createBackup') }}
                  </AppActionButton>
                </RouterLink>
              </SettingsRow>

              <SettingsRow
                align="end"
                :hint="t('pages.userSettings.session.hint')"
                :index="canCreateBackup ? 1 : 0"
                :label="t('pages.userSettings.session.title')"
              >
                <AppActionButton
                  icon="bi bi-box-arrow-right"
                  :loading="signingOut"
                  variant="danger"
                  @click="signOut(handleLogout)"
                >
                  {{ t('pages.userSettings.session.action') }}
                </AppActionButton>
              </SettingsRow>
            </SettingsCard>
          </div>
        </div>
      </div>
    </template>
  </AppShell>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppShell from '@/components/layout/AppShell.vue'
import { useSectionNavStore } from '@/features/navigation/model/stores/sectionNav.store'
import { resizeAvatar } from '@/features/user-settings/lib/resizeAvatar'
import { useUserSettingsPage } from '@/features/user-settings/model/composables/useUserSettingsPage'
import { passwordMeetsRules } from '@/features/account/lib/passwordRules'
import PasswordRules from '@/features/account/ui/components/PasswordRules.vue'
import SessionsCard from '@/features/account/ui/components/SessionsCard.vue'
import TwoFactorCard from '@/features/account/ui/components/TwoFactorCard.vue'
import PasswordStrength from '@/features/user-settings/ui/components/PasswordStrength.vue'
import AppActionButton from '@/components/common/AppActionButton.vue'
import SettingsCard from '@/features/user-settings/ui/components/SettingsCard.vue'
import SettingsInput from '@/features/user-settings/ui/components/SettingsInput.vue'
import SettingsRow from '@/features/user-settings/ui/components/SettingsRow.vue'
import SettingsSegmented from '@/features/user-settings/ui/components/SettingsSegmented.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'
import { describeApiError } from '@/lib/apiErrors'
import { useAuthStore } from '@/store/auth.store'
import { useUiStore } from '@/store/ui.store'

const { t, locale } = useI18n()
const route = useRoute()
const toast = useToast()
const uiStore = useUiStore()
const authStore = useAuthStore()
const sectionNav = useSectionNavStore()

const {
  draftProfile,
  draftNotifications,
  draftSecurity,
  canUpdateProfile,
  canUpdateSecurity,
  canUpdateNotifications,
  canCreateBackup,
  initialize,
  saveProfile,
  saveNotifications,
} = useUserSettingsPage()

const sections = [
  { key: 'profile', icon: 'bi bi-person-vcard' },
  { key: 'security', icon: 'bi bi-shield-lock' },
  { key: 'twoFactor', icon: 'bi bi-phone-vibrate' },
  { key: 'sessions', icon: 'bi bi-laptop' },
  { key: 'notifications', icon: 'bi bi-bell' },
  { key: 'appearance', icon: 'bi bi-palette2' },
  { key: 'advanced', icon: 'bi bi-sliders2' },
]

const notificationRows = [
  'emailScheduleUpdates',
  'emailReminders',
  'weeklyDigest',
  'pushAnnouncements',
  'pushSystemAlerts',
]

const localeOptions = computed(() => [
  { value: 'ar', label: t('common.arabic') },
  { value: 'en', label: t('common.english') },
])

const motionOptions = computed(() => [
  { value: 'full', label: t('pages.userSettings.appearance.motionFull'), icon: 'bi bi-stars' },
  {
    value: 'reduced',
    label: t('pages.userSettings.appearance.motionReduced'),
    icon: 'bi bi-pause-circle',
  },
])

/* ---- Identity ----------------------------------------------------------- */

const roleLabel = computed(() => (authStore.roleKey ? t(`roles.${authStore.roleKey}`) : '—'))

const memberSince = computed(() => {
  const raw = authStore.user?.created_at
  if (!raw) return ''
  const date = new Date(raw)
  if (Number.isNaN(date.getTime())) return ''
  return new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
    month: 'long',
    year: 'numeric',
  }).format(date)
})

function initial(user) {
  return (draftProfile.value.name || user?.name || '?').trim().charAt(0).toUpperCase()
}

// Re-keys the header avatar so every new photo springs in.
const avatarKey = ref(0)
watch(
  () => draftProfile.value.avatar_url,
  () => {
    avatarKey.value += 1
  },
)

/* ---- Dirty tracking ----------------------------------------------------- */

const ready = ref(false)
const baseline = reactive({ profile: '', notifications: '' })

function snapshot(keys = ['profile', 'notifications']) {
  if (keys.includes('profile')) baseline.profile = JSON.stringify(draftProfile.value)
  if (keys.includes('notifications'))
    baseline.notifications = JSON.stringify(draftNotifications.value)
}

const profileDirty = computed(
  () => ready.value && JSON.stringify(draftProfile.value) !== baseline.profile,
)
const notificationsDirty = computed(
  () => ready.value && JSON.stringify(draftNotifications.value) !== baseline.notifications,
)
const isDirty = computed(() => profileDirty.value || notificationsDirty.value)
const dirtyBySection = computed(() => ({
  profile: profileDirty.value,
  notifications: notificationsDirty.value,
}))

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const nameInvalid = computed(() => profileDirty.value && !draftProfile.value.name?.trim())
const emailInvalid = computed(
  () => profileDirty.value && !EMAIL_PATTERN.test(draftProfile.value.email?.trim() ?? ''),
)

function setNotification(key, value) {
  if (!draftNotifications.value) return
  draftNotifications.value[key] = value
}

function discard(key) {
  if (key === 'profile') draftProfile.value = JSON.parse(baseline.profile)
  else draftNotifications.value = JSON.parse(baseline.notifications)
}

/* ---- Saving ------------------------------------------------------------- */

const savingCard = ref('')
const savedCard = ref('')
let savedTimer = 0

function flashSaved(key) {
  savedCard.value = key
  window.clearTimeout(savedTimer)
  savedTimer = window.setTimeout(() => {
    if (savedCard.value === key) savedCard.value = ''
  }, 2800)
}

const notificationsErrorKeys = {
  NO_TOKEN: 'pages.userSettings.errors.notificationsSaveNeedLogin',
  UNAUTHORIZED: 'pages.userSettings.errors.notificationsSaveNeedLogin',
  FORBIDDEN: 'pages.userSettings.errors.notificationsSaveForbidden',
  NETWORK_OR_SERVER: 'pages.userSettings.errors.notificationsSaveServer',
  INVALID: 'pages.userSettings.errors.notificationsSaveFailed',
  NO_USER: 'pages.userSettings.errors.notificationsSaveFailed',
}

async function saveCard(key) {
  if (savingCard.value) return
  savingCard.value = key
  try {
    if (key === 'profile') {
      if (nameInvalid.value || emailInvalid.value) {
        toast.error(t('pages.userSettings.errors.profileInvalid'))
        return
      }
      if (!(await saveProfile())) {
        toast.error(t('pages.userSettings.errors.profileSaveFailed'))
        return
      }
      // Re-read what the server stored (e.g. the normalised email).
      draftProfile.value = {
        name: authStore.user?.name ?? '',
        email: authStore.user?.email ?? '',
        avatar_url: authStore.user?.avatar_url ?? '',
      }
      snapshot(['profile'])
    } else {
      const result = await saveNotifications()
      if (!result.ok) {
        toast.error(
          t(
            notificationsErrorKeys[result.code] ??
              'pages.userSettings.errors.notificationsSaveFailed',
          ),
        )
        return
      }
      snapshot(['notifications'])
    }
    flashSaved(key)
  } finally {
    savingCard.value = ''
  }
}

/* ---- Password ----------------------------------------------------------- */

const updatingPassword = ref(false)

const passwordsMatch = computed(
  () =>
    Boolean(draftSecurity.value.confirmPassword) &&
    draftSecurity.value.newPassword === draftSecurity.value.confirmPassword,
)
const confirmMismatch = computed(
  () => Boolean(draftSecurity.value.confirmPassword) && !passwordsMatch.value,
)
// The same rules the server enforces: length, a letter and a digit.
const canSubmitPassword = computed(
  () =>
    canUpdateSecurity.value &&
    draftSecurity.value.currentPassword.length > 0 &&
    passwordMeetsRules(draftSecurity.value.newPassword) &&
    passwordsMatch.value,
)

const passwordErrorKeys = {
  PASSWORD_MISMATCH: 'pages.userSettings.errors.passwordMismatch',
  INVALID_CURRENT_PASSWORD: 'pages.userSettings.errors.invalidCurrentPassword',
  WEAK_PASSWORD: 'pages.userSettings.errors.weakPassword',
  SAME_PASSWORD: 'pages.userSettings.errors.samePassword',
}

/** When the password last changed, or that it never has. */
const passwordNote = computed(() => {
  const raw = authStore.user?.password_updated_at
  const date = raw ? new Date(raw) : null
  if (!date || Number.isNaN(date.getTime())) return t('pages.userSettings.footer.securityNote')
  const formatted = new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  }).format(date)
  return t('account.password.lastChanged', { date: formatted })
})

async function submitPassword() {
  if (!canSubmitPassword.value || updatingPassword.value) return
  if (draftSecurity.value.newPassword === draftSecurity.value.currentPassword) {
    toast.error(t(passwordErrorKeys.SAME_PASSWORD))
    return
  }
  updatingPassword.value = true
  try {
    // The server answers with the refreshed session; every other device is
    // signed out, and the history rule (not one of the last five) is checked.
    await authStore.changePassword({
      currentPassword: draftSecurity.value.currentPassword,
      password: draftSecurity.value.newPassword,
    })
    draftSecurity.value = { currentPassword: '', newPassword: '', confirmPassword: '' }
    flashSaved('security')
    toast.success(t('account.password.success'))
  } catch (error) {
    toast.error(
      describeApiError(error, { fallbackKey: 'pages.userSettings.errors.passwordUpdateFailed' }),
    )
  } finally {
    updatingPassword.value = false
  }
}

/* ---- Avatar ------------------------------------------------------------- */

const ALLOWED_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml']
// Source cap only: the image is cropped and re-encoded to a few KB before saving.
const MAX_BYTES = 10 * 1024 * 1024

const dragging = ref(false)
let dragDepth = 0

function onDragEnter() {
  if (!canUpdateProfile.value) return
  dragDepth += 1
  dragging.value = true
}

// Counting enters/leaves keeps the highlight steady while crossing children.
function onDragLeave() {
  dragDepth = Math.max(0, dragDepth - 1)
  if (dragDepth === 0) dragging.value = false
}

function dropAvatar(event) {
  dragDepth = 0
  dragging.value = false
  if (!canUpdateProfile.value) return
  acceptAvatar(event.dataTransfer?.files?.[0])
}

function pickAvatar(event) {
  const file = event.target.files?.[0]
  event.target.value = ''
  acceptAvatar(file)
}

async function acceptAvatar(file) {
  if (!file) return
  if (!ALLOWED_TYPES.includes(file.type)) {
    toast.error(t('pages.userSettings.errors.avatarInvalidType'))
    return
  }
  if (file.size > MAX_BYTES) {
    toast.error(t('pages.userSettings.errors.avatarTooLarge'))
    return
  }
  try {
    draftProfile.value.avatar_url = await resizeAvatar(file)
  } catch {
    toast.error(t('pages.userSettings.errors.avatarProcessFailed'))
  }
}

/* ---- Advanced ----------------------------------------------------------- */

const signingOut = ref(false)

async function signOut(handleLogout) {
  signingOut.value = true
  try {
    await handleLogout()
  } finally {
    signingOut.value = false
  }
}

/* ---- Scroll-spy navigation and reveal-on-scroll ------------------------- */

const rootEl = ref(null)
const active = ref(sections[0].key)
const revealed = reactive(new Set())
const revealDelay = reactive({})

let scroller = null
let observer = null
let frame = 0
let spyLockedUntil = 0

function sectionNode(key) {
  return document.getElementById(`us-${key}`)
}

function measureActive() {
  frame = 0
  if (!scroller || performance.now() < spyLockedUntil) return

  const overflow = scroller.scrollHeight - scroller.clientHeight
  if (overflow > 8 && scroller.scrollTop >= overflow - 8) {
    active.value = sections[sections.length - 1].key
    return
  }

  const top = scroller.getBoundingClientRect().top
  let current = sections[0].key
  for (const section of sections) {
    const node = sectionNode(section.key)
    if (node && node.getBoundingClientRect().top - top <= 150) current = section.key
  }
  active.value = current
}

function onScroll() {
  if (!frame) frame = requestAnimationFrame(measureActive)
}

function goTo(key, { instant = false } = {}) {
  const node = sectionNode(key)
  if (!node) return
  active.value = key
  revealed.add(key)
  // Hold the highlight on the chosen item while the smooth scroll runs.
  spyLockedUntil = performance.now() + 900
  node.scrollIntoView({
    behavior: instant || uiStore.isMotionReduced ? 'auto' : 'smooth',
    block: 'start',
  })
}

// The sidebar highlights whichever section is in view…
watch(active, (key) => sectionNav.setActive(key), { immediate: true })

// …and asks the page to scroll when one of its sub-items is clicked.
watch(
  () => sectionNav.request,
  (request) => {
    if (request) goTo(request.id)
  },
)

function goToFirstDirty() {
  const key = sections.find((section) => dirtyBySection.value[section.key])?.key
  if (key) goTo(key)
}

function setupReveal() {
  const nodes = [...(rootEl.value?.querySelectorAll('[data-reveal]') ?? [])]
  const keyOf = (node) => node.id.replace(/^us-/, '')

  if (typeof IntersectionObserver === 'undefined') {
    nodes.forEach((node) => revealed.add(keyOf(node)))
    return
  }

  observer = new IntersectionObserver(
    (entries) => {
      // Cards entering together cascade rather than landing as one block.
      entries
        .filter((entry) => entry.isIntersecting)
        .forEach((entry, order) => {
          const key = keyOf(entry.target)
          revealDelay[key] = order * 110
          revealed.add(key)
          observer.unobserve(entry.target)
        })
    },
    { root: scroller, threshold: 0.08, rootMargin: '0px 0px -5% 0px' },
  )
  nodes.forEach((node) => observer.observe(node))
}

onMounted(async () => {
  scroller = rootEl.value?.closest('.shell__page') ?? null
  scroller?.addEventListener('scroll', onScroll, { passive: true })
  setupReveal()

  // Arriving from a sidebar sub-item (or a shared link) such as /settings#security.
  const fromHash = route.hash.replace(/^#/, '')
  if (sections.some((section) => section.key === fromHash)) {
    requestAnimationFrame(() => goTo(fromHash, { instant: true }))
  }

  try {
    await initialize()
  } finally {
    snapshot()
    ready.value = true
  }
})

onBeforeUnmount(() => {
  scroller?.removeEventListener('scroll', onScroll)
  observer?.disconnect()
  if (frame) cancelAnimationFrame(frame)
  window.clearTimeout(savedTimer)
  sectionNav.setActive('')
})
</script>

<style scoped>
.us {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 24px);
  max-width: 1060px;
  margin-inline: auto;
  padding-bottom: 48px;
}

/* ---- Identity header ---------------------------------------------------- */

.idc {
  position: relative;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: idc-in 760ms var(--ot-ease-out) both;
}

@keyframes idc-in {
  0% {
    opacity: 0;
    transform: translateY(-14px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.idc__cover {
  position: relative;
  height: 124px;
  overflow: hidden;
  background: linear-gradient(
    115deg,
    #3b2fd9 0%,
    var(--ot-brand-500) 36%,
    #8b5cf6 66%,
    #22d3ee 100%
  );
}

.idc__cover::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(
    100deg,
    transparent 30%,
    rgba(255, 255, 255, 0.24) 50%,
    transparent 70%
  );
  transform: translateX(-100%);
  animation: sheen 7s var(--ot-ease) 1.4s infinite;
}

@keyframes sheen {
  0% {
    transform: translateX(-100%);
  }
  30%,
  100% {
    transform: translateX(100%);
  }
}

.idc__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(40px);
  mix-blend-mode: screen;
  opacity: 0.8;
}

.idc__orb--a {
  width: 280px;
  height: 280px;
  top: -140px;
  inset-inline-start: 6%;
  background: radial-gradient(circle, #f0abfc 0%, transparent 66%);
  animation: orb-a 14s var(--ot-ease) infinite alternate;
}

.idc__orb--b {
  width: 340px;
  height: 340px;
  top: -170px;
  inset-inline-end: 10%;
  background: radial-gradient(circle, #67e8f9 0%, transparent 66%);
  animation: orb-b 18s var(--ot-ease) infinite alternate;
}

.idc__orb--c {
  width: 220px;
  height: 220px;
  bottom: -150px;
  inset-inline-start: 44%;
  background: radial-gradient(circle, #fde68a 0%, transparent 66%);
  animation: orb-c 12s var(--ot-ease) infinite alternate;
}

@keyframes orb-a {
  100% {
    transform: translate3d(120px, 40px, 0) scale(1.2);
  }
}

@keyframes orb-b {
  100% {
    transform: translate3d(-140px, 60px, 0) scale(0.85);
  }
}

@keyframes orb-c {
  100% {
    transform: translate3d(-90px, -50px, 0) scale(1.3);
  }
}

.idc__mesh {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(rgba(255, 255, 255, 0.4) 1px, transparent 1px);
  background-size: 18px 18px;
  -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.85), transparent 90%);
  mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.85), transparent 90%);
  animation: mesh-drift 40s linear infinite;
}

@keyframes mesh-drift {
  to {
    background-position: 180px 0;
  }
}

.idc__body {
  position: relative;
  display: flex;
  align-items: flex-end;
  gap: 20px;
  padding: 0 28px 22px;
}

.idc__avatar {
  position: relative;
  display: grid;
  place-items: center;
  width: 100px;
  height: 100px;
  flex-shrink: 0;
  margin-top: -50px;
  border-radius: 30px;
  border: 4px solid var(--ot-surface);
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  font-size: 2.2rem;
  font-weight: 800;
  box-shadow: var(--ot-shadow-lg);
  overflow: hidden;
  animation: avatar-pop 900ms var(--ot-ease-spring) 220ms both;
}

@keyframes avatar-pop {
  0% {
    opacity: 0;
    transform: translateY(18px) scale(0.6) rotate(-10deg);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.idc__avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.avatar-enter-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-spring);
}

.avatar-leave-active {
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.avatar-enter-from {
  opacity: 0;
  transform: scale(0.5) rotate(-12deg);
}

.avatar-leave-to {
  opacity: 0;
}

.idc__text {
  flex: 1;
  min-width: 0;
  padding-top: 14px;
  animation: idc-text 700ms var(--ot-ease-out) 320ms both;
}

@keyframes idc-text {
  0% {
    opacity: 0;
    transform: translateY(10px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.idc__name {
  margin: 0;
  font-size: clamp(1.25rem, 2vw, 1.6rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.idc__mail {
  margin: 2px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

.idc__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 26px;
  padding: 0 11px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.chip--role {
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700);
}

/* ---- Save status -------------------------------------------------------- */

.idc__status {
  flex-shrink: 0;
  align-self: center;
  margin-top: 14px;
  display: inline-flex;
  align-items: center;
  height: 36px;
  padding: 0 14px;
  border-radius: var(--ot-r-pill);
  border: 1px solid color-mix(in srgb, var(--ot-emerald) 30%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-emerald) 8%, var(--ot-surface));
  color: #047857;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: default;
  animation: idc-text 700ms var(--ot-ease-out) 420ms both;
  transition:
    background var(--ot-d-slow) var(--ot-ease),
    border-color var(--ot-d-slow) var(--ot-ease),
    color var(--ot-d-slow) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.idc__status.is-pending {
  border-color: color-mix(in srgb, var(--ot-amber) 45%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-amber) 11%, var(--ot-surface));
  color: #b45309;
  cursor: pointer;
}

.idc__status.is-pending:hover {
  transform: translateY(-1px);
}

.idc__status:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.idc__status-text {
  display: inline-flex;
  align-items: center;
  gap: 8px;
}

.idc__status-dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-emerald);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-emerald) 22%, transparent);
}

.is-pending .idc__status-dot {
  background: var(--ot-amber);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-amber) 25%, transparent);
  animation: blink 1.4s var(--ot-ease) infinite;
}

@keyframes blink {
  50% {
    opacity: 0.35;
  }
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.swap-enter-from {
  opacity: 0;
  transform: translateY(8px);
}

.swap-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

/* ---- Body ----------------------------------------------------------------- */

.us__body {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 12px;
}

.cards {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(16px, 1.8vw, 22px);
  min-width: 0;
}

/* ---- Section strip (narrow screens only) ----------------------------------- */

/* On desktop the sidebar's Settings sub-menu lists these sections. */
.nav {
  display: none;
}

.nav__dot {
  width: 7px;
  height: 7px;
  flex-shrink: 0;
  border-radius: 50%;
  background: var(--ot-amber);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-amber) 25%, transparent);
  animation: blink 1.4s var(--ot-ease) infinite;
}

.badge-enter-active,
.badge-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.badge-enter-from,
.badge-leave-to {
  opacity: 0;
  transform: scale(0);
}

/* ---- Photo row ------------------------------------------------------------ */

.photo {
  display: flex;
  align-items: center;
  gap: 16px;
  min-width: 0;
}

.photo__preview {
  position: relative;
  display: grid;
  place-items: center;
  width: 60px;
  height: 60px;
  flex-shrink: 0;
  border-radius: 18px;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  font-size: 1.4rem;
  font-weight: 800;
  overflow: hidden;
  box-shadow: var(--ot-shadow-glow-soft);
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.photo__preview img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.photo__drop {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  background: rgba(76, 64, 196, 0.72);
  color: #fff;
  font-size: 22px;
  opacity: 0;
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.photo__side {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  min-width: 0;
}

.photo__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.photo__formats {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* Visually hidden but still focusable, so the label button is reachable by keyboard. */
.photo__file {
  position: absolute;
  width: 1px;
  height: 1px;
  opacity: 0;
  overflow: hidden;
  clip-path: inset(50%);
}

.cards .photo-row.is-dragging {
  background: color-mix(in srgb, var(--ot-brand-500) 7%, transparent);
  box-shadow: inset 0 0 0 2px color-mix(in srgb, var(--ot-brand-500) 45%, transparent);
}

.cards .photo-row.is-dragging .photo__preview {
  transform: scale(1.1) rotate(-5deg);
}

.cards .photo-row.is-dragging .photo__drop {
  opacity: 1;
}

/* ---- Password match line ---------------------------------------------------- */

.match {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #be123c;
}

.match.is-ok {
  color: #047857;
}

.hint-enter-active,
.hint-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.hint-enter-from,
.hint-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

/* ---- Narrow layouts ----------------------------------------------------------- */

/* Matches the shell's drawer breakpoint: once the sidebar is hidden, the
   sections move into a sticky strip of pills at the top of the page. */
@media (max-width: 992px) {
  .nav {
    display: block;
    position: sticky;
    top: 0;
    z-index: 6;
    padding-block: 8px;
    background: color-mix(in srgb, var(--ot-bg) 88%, transparent);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
  }

  .nav__list {
    display: flex;
    gap: 6px;
    overflow-x: auto;
    scrollbar-width: none;
  }

  .nav__list::-webkit-scrollbar {
    display: none;
  }

  .nav__item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    flex-shrink: 0;
    height: 38px;
    padding: 0 14px;
    border-radius: var(--ot-r-pill);
    background: var(--ot-surface);
    border: 1px solid var(--ot-border);
    color: var(--ot-text-muted);
    font-size: var(--ot-t-sm);
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
    transition:
      color var(--ot-d-base) var(--ot-ease),
      background var(--ot-d-base) var(--ot-ease),
      border-color var(--ot-d-base) var(--ot-ease);
    animation: nav-in 520ms var(--ot-ease-out) both;
    animation-delay: calc(160ms + var(--i) * 60ms);
  }

  .nav__item.is-active {
    background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-brand-700));
    border-color: transparent;
    color: #fff;
  }

  .nav__item:focus-visible {
    outline: none;
    box-shadow: var(--ot-ring);
  }

  .cards > [data-reveal] {
    scroll-margin-top: 70px;
  }
}

@keyframes nav-in {
  0% {
    opacity: 0;
    transform: translateY(8px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

@media (max-width: 720px) {
  .idc__cover {
    height: 100px;
  }

  .idc__body {
    flex-direction: column;
    align-items: center;
    gap: 10px;
    padding: 0 18px 20px;
    text-align: center;
  }

  .idc__avatar {
    width: 88px;
    height: 88px;
    margin-top: -44px;
    border-radius: 26px;
  }

  .idc__text {
    padding-top: 0;
  }

  .idc__chips {
    justify-content: center;
  }

  .idc__status {
    margin-top: 4px;
  }
}

@media (max-width: 460px) {
  .photo {
    flex-direction: column;
    align-items: flex-start;
  }
}

.rules-list {
  margin-top: 10px;
}
</style>
