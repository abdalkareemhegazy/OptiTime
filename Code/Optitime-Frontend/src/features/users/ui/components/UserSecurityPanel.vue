<template>
  <div class="usp">
    <!-- Sign-in lock -->
    <div class="usp__row">
      <div class="usp__meta">
        <span class="usp__label">{{ t(`${KEY}.lock.title`) }}</span>
        <span class="usp__hint">{{ lockHint }}</span>
      </div>
      <div class="usp__control">
        <span class="usp__chip" :class="locked ? 'is-bad' : 'is-good'">
          <i :class="locked ? 'bi bi-lock-fill' : 'bi bi-unlock'" aria-hidden="true"></i>
          {{ locked ? t(`${KEY}.lock.locked`) : t(`${KEY}.lock.open`) }}
        </span>
        <AppActionButton
          v-if="canManage && (locked || user.failedAttempts > 0)"
          icon="bi bi-unlock-fill"
          :loading="busy === 'unlock'"
          @click="unlock"
        >
          {{ t(`${KEY}.lock.unlock`) }}
        </AppActionButton>
      </div>
    </div>

    <!-- Password -->
    <div class="usp__row">
      <div class="usp__meta">
        <span class="usp__label">{{ t(`${KEY}.password.title`) }}</span>
        <span class="usp__hint">{{ passwordHint }}</span>
      </div>
      <div class="usp__control">
        <span v-if="user.mustChangePassword" class="usp__chip is-warn">
          <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
          {{ t(`${KEY}.password.pending`) }}
        </span>
        <AppActionButton
          v-if="canManage"
          icon="bi bi-envelope-arrow-up"
          :loading="busy === 'reset'"
          @click="sendReset"
        >
          {{ t(`${KEY}.password.send`) }}
        </AppActionButton>
      </div>
    </div>

    <!-- Two-factor sign-in -->
    <div class="usp__row">
      <div class="usp__meta">
        <span class="usp__label">{{ t('account.twoFactor.title') }}</span>
        <span class="usp__hint">{{
          user.twoFactor ? t(`${KEY}.twoFactor.onHint`) : t(`${KEY}.twoFactor.offHint`)
        }}</span>
      </div>
      <div class="usp__control">
        <span class="usp__chip" :class="user.twoFactor ? 'is-good' : ''">
          <i
            :class="user.twoFactor ? 'bi bi-shield-fill-check' : 'bi bi-shield'"
            aria-hidden="true"
          ></i>
          {{ user.twoFactor ? t('account.twoFactor.statusOn') : t('account.twoFactor.statusOff') }}
        </span>
        <AppActionButton
          v-if="canManage && user.twoFactor && !isSelf"
          icon="bi bi-shield-x"
          :loading="busy === 'twoFactor'"
          variant="danger"
          @click="confirm = 'twoFactor'"
        >
          {{ t(`${KEY}.twoFactor.reset`) }}
        </AppActionButton>
      </div>
    </div>

    <!-- Devices -->
    <div class="usp__row usp__row--stack">
      <div class="usp__row-head">
        <div class="usp__meta">
          <span class="usp__label">{{ t(`${KEY}.sessions.title`) }}</span>
          <span class="usp__hint">{{
            t(`${KEY}.sessions.count`, { count: sessions.length })
          }}</span>
        </div>
        <AppActionButton
          v-if="canManage && sessions.length && !isSelf"
          icon="bi bi-box-arrow-right"
          :loading="busy === 'sessions'"
          variant="danger"
          @click="confirm = 'sessions'"
        >
          {{ t(`${KEY}.sessions.endAll`) }}
        </AppActionButton>
      </div>
      <ul v-if="sessions.length" class="usp__list">
        <li v-for="session in sessions.slice(0, 4)" :key="session.id">
          <i class="bi bi-laptop" aria-hidden="true"></i>
          <span class="usp__list-main">{{ deviceName(session) }}</span>
          <span class="usp__list-sub">{{ sessionTime(session) }}</span>
        </li>
      </ul>
    </div>

    <!-- Recent sign-ins -->
    <div class="usp__row usp__row--stack">
      <div class="usp__meta">
        <span class="usp__label">{{ t(`${KEY}.attempts.title`) }}</span>
        <span class="usp__hint">{{ t(`${KEY}.attempts.hint`) }}</span>
      </div>
      <ul v-if="attempts.length" class="usp__list">
        <li
          v-for="attempt in attempts.slice(0, 6)"
          :key="attempt.id"
          :class="{ 'is-fail': !attempt.succeeded }"
        >
          <i
            :class="attempt.succeeded ? 'bi bi-check-circle-fill' : 'bi bi-x-circle-fill'"
            aria-hidden="true"
          ></i>
          <span class="usp__list-main">
            {{
              attempt.succeeded
                ? t(`${KEY}.attempts.ok`)
                : t(`${KEY}.attempts.reasons.${attempt.failure_reason || 'invalid_credentials'}`)
            }}
          </span>
          <span class="usp__list-sub" dir="ltr">{{ attempt.ip }}</span>
          <span class="usp__list-sub">{{ relativeTime(attempt.created_at, locale) }}</span>
        </li>
      </ul>
      <p v-else class="usp__empty">{{ t(`${KEY}.attempts.none`) }}</p>
    </div>

    <!-- Sign in as this person -->
    <div v-if="canImpersonate" class="usp__row usp__row--accent">
      <div class="usp__meta">
        <span class="usp__label">{{ t('account.impersonation.action') }}</span>
        <span class="usp__hint">{{ t(`${KEY}.impersonate.hint`) }}</span>
      </div>
      <AppActionButton
        icon="bi bi-incognito"
        :loading="busy === 'impersonate'"
        variant="primary"
        @click="impersonate"
      >
        {{ t('account.impersonation.action') }}
      </AppActionButton>
    </div>

    <AppConfirmDialog
      :open="confirm === 'twoFactor'"
      :title="t(`${KEY}.twoFactor.confirmTitle`)"
      :message="t(`${KEY}.twoFactor.confirmBody`)"
      :confirm-text="t(`${KEY}.twoFactor.reset`)"
      :cancel-text="t('account.stepUp.cancel')"
      @cancel="confirm = ''"
      @confirm="resetTwoFactor"
    />
    <AppConfirmDialog
      :open="confirm === 'sessions'"
      :title="t(`${KEY}.sessions.confirmTitle`)"
      :message="t(`${KEY}.sessions.confirmBody`)"
      :confirm-text="t(`${KEY}.sessions.endAll`)"
      :cancel-text="t('account.stepUp.cancel')"
      @cancel="confirm = ''"
      @confirm="endSessions"
    />
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import { usersService } from '@/features/users/api/users.service'
import { describeApiError } from '@/lib/apiErrors'
import { describeUserAgent } from '@/lib/deviceLabel'
import { formatDay } from '@/lib/roleLabels'
import { relativeTime } from '@/lib/relativeTime'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.usersManagement.editor.security'

/**
 * What an administrator can see and do about one account's security. Every
 * action is also refused by the server when it should be.
 */
const props = defineProps({
  view: { type: Object, required: true },
  canManage: { type: Boolean, default: false },
})

const emit = defineEmits(['changed', 'impersonated'])

const { t, locale } = useI18n()
const toast = useToast()
const router = useRouter()
const authStore = useAuthStore()

const sessions = ref([])
const attempts = ref([])
const busy = ref('')
const confirm = ref('')

const user = computed(() => props.view.user)
const isSelf = computed(() => props.view.isSelf)
const locked = computed(
  () =>
    user.value.status === 'locked' ||
    (user.value.lockedUntil && new Date(user.value.lockedUntil).getTime() > Date.now()),
)

const lockHint = computed(() => {
  if (locked.value && user.value.lockedUntil) {
    return t(`${KEY}.lock.until`, { time: relativeTime(user.value.lockedUntil, locale.value) })
  }
  if (user.value.failedAttempts > 0) {
    return t(`${KEY}.lock.failed`, { count: user.value.failedAttempts })
  }
  return t(`${KEY}.lock.hint`)
})

const passwordHint = computed(() =>
  user.value.passwordUpdatedAt
    ? t('account.password.lastChanged', { date: formatDay(user.value.passwordUpdatedAt) })
    : t('account.password.neverChanged'),
)

const canImpersonate = computed(
  () =>
    authStore.hasPermission('users.impersonate') &&
    !authStore.isImpersonating &&
    !isSelf.value &&
    !props.view.isProtected &&
    !user.value.isAdministrator &&
    props.view.isActive,
)

function deviceName(session) {
  const named = String(session.device ?? '').trim()
  if (named && named !== 'web' && named !== 'api') return named
  return describeUserAgent(session.user_agent) || t('account.sessions.unknownDevice')
}

function sessionTime(session) {
  const at = session.last_used_at || session.created_at
  return at ? t('account.sessions.lastUsed', { time: relativeTime(at, locale.value) }) : ''
}

async function load() {
  try {
    const [sessionRows, attemptRows] = await Promise.all([
      usersService.getSessions(props.view.id),
      usersService.getLoginAttempts(props.view.id),
    ])
    sessions.value = sessionRows
    attempts.value = attemptRows
  } catch {
    sessions.value = []
    attempts.value = []
  }
}

async function run(name, action, successKey) {
  busy.value = name
  try {
    await action()
    if (successKey) toast.success(t(successKey))
    emit('changed')
    await load()
  } catch (error) {
    if (error?.code !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
  } finally {
    busy.value = ''
  }
}

function unlock() {
  return run('unlock', () => usersService.unlock(props.view.id), `${KEY}.lock.done`)
}

function sendReset() {
  return run('reset', () => usersService.sendResetCode(props.view.id), `${KEY}.password.sent`)
}

function resetTwoFactor() {
  confirm.value = ''
  return run('twoFactor', () => usersService.resetTwoFactor(props.view.id), `${KEY}.twoFactor.done`)
}

function endSessions() {
  confirm.value = ''
  return run('sessions', () => usersService.endSessions(props.view.id), `${KEY}.sessions.done`)
}

async function impersonate() {
  busy.value = 'impersonate'
  try {
    await authStore.startImpersonation(props.view.id)
    emit('impersonated')
    toast.success(t('account.impersonation.started', { name: props.view.name }))
    await router.push({ name: 'dashboard' })
  } catch (error) {
    if (error?.code !== 'AUTH_STEP_UP_REQUIRED') toast.error(describeApiError(error))
  } finally {
    busy.value = ''
  }
}

onMounted(load)
</script>

<style scoped>
.usp {
  display: grid;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  overflow: hidden;
}

.usp__row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  min-height: 64px;
  padding: 12px 16px;
}

.usp__row + .usp__row {
  border-top: 1px solid var(--ot-border-soft);
}

.usp__row--stack {
  display: grid;
  gap: 10px;
}

.usp__row--accent {
  background: color-mix(in srgb, var(--ot-brand-500) 5%, transparent);
}

.usp__row-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
}

.usp__meta {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.usp__label {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.usp__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.usp__control {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.usp__chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  white-space: nowrap;
}

.usp__chip.is-good {
  background: color-mix(in srgb, var(--ot-success) 12%, transparent);
  border-color: color-mix(in srgb, var(--ot-success) 40%, transparent);
  color: color-mix(in srgb, var(--ot-success) 70%, #064e3b);
}

.usp__chip.is-bad {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  border-color: color-mix(in srgb, var(--ot-danger) 40%, transparent);
  color: #be123c;
}

.usp__chip.is-warn {
  background: color-mix(in srgb, var(--ot-warning) 14%, transparent);
  border-color: color-mix(in srgb, var(--ot-warning) 45%, transparent);
  color: color-mix(in srgb, var(--ot-warning) 60%, #7c2d12);
}

.usp__list {
  display: grid;
  gap: 2px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.usp__list li {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 6px 8px;
  border-radius: var(--ot-r-sm);
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.usp__list li:nth-child(odd) {
  background: color-mix(in srgb, var(--ot-surface-2) 60%, transparent);
}

.usp__list li i {
  color: var(--ot-success);
}

.usp__list li.is-fail i {
  color: var(--ot-danger);
}

.usp__list li .bi-laptop {
  color: var(--ot-text-faint);
}

.usp__list-main {
  flex: 1;
  min-width: 0;
  font-weight: 700;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.usp__list-sub {
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.usp__empty {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

@media (max-width: 560px) {
  .usp__row {
    flex-wrap: wrap;
  }
}
</style>
