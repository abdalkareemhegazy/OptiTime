<template>
  <SettingsCard
    anchor="us-sessions"
    data-reveal
    :description="t('account.sessions.subtitle')"
    icon="bi bi-laptop"
    :note="t('account.sessions.endOthersBody')"
    note-icon="bi bi-info-circle"
    :revealed="revealed"
    :style="{ '--reveal-delay': `${revealDelay}ms` }"
    :title="t('account.sessions.title')"
  >
    <SettingsRow
      v-for="(session, index) in sessions"
      :key="session.id"
      align="end"
      :hint="hintFor(session)"
      :index="index"
      :label="deviceName(session)"
    >
      <div class="sc__control">
        <span v-if="session.is_current" class="sc__current">
          <span class="sc__pulse" aria-hidden="true"></span>
          {{ t('account.sessions.current') }}
        </span>
        <AppActionButton
          v-else
          icon="bi bi-x-circle"
          :loading="ending === session.id"
          variant="quiet"
          @click="endOne(session)"
        >
          {{ t('account.sessions.end') }}
        </AppActionButton>
      </div>
    </SettingsRow>

    <SettingsRow
      v-if="!loading && sessions.length <= 1"
      align="end"
      :index="sessions.length"
      :label="t('account.sessions.empty')"
    >
      <i class="bi bi-check2-circle sc__ok" aria-hidden="true"></i>
    </SettingsRow>

    <template #actions>
      <AppActionButton
        :disabled="otherCount === 0"
        icon="bi bi-box-arrow-right"
        :loading="endingOthers"
        variant="danger"
        @click="confirmOthers = true"
      >
        {{ t('account.sessions.endOthers') }}
      </AppActionButton>
    </template>
  </SettingsCard>

  <AppConfirmDialog
    :open="confirmOthers"
    :title="t('account.sessions.endOthersTitle')"
    :message="t('account.sessions.endOthersBody')"
    :confirm-text="t('account.sessions.endOthers')"
    :cancel-text="t('account.stepUp.cancel')"
    @cancel="confirmOthers = false"
    @confirm="endOthers"
  />
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import { authService } from '@/features/auth/api/auth.service'
import SettingsCard from '@/features/user-settings/ui/components/SettingsCard.vue'
import SettingsRow from '@/features/user-settings/ui/components/SettingsRow.vue'
import { describeApiError } from '@/lib/apiErrors'
import { describeUserAgent } from '@/lib/deviceLabel'
import { relativeTime } from '@/lib/relativeTime'

defineProps({
  revealed: { type: Boolean, default: false },
  revealDelay: { type: Number, default: 0 },
})

const { t, locale } = useI18n()
const toast = useToast()

const sessions = ref([])
const loading = ref(true)
const ending = ref('')
const endingOthers = ref(false)
const confirmOthers = ref(false)

const otherCount = computed(() => sessions.value.filter((session) => !session.is_current).length)

function deviceName(session) {
  const named = String(session.device ?? '').trim()
  if (named && named !== 'web' && named !== 'api') return named
  return describeUserAgent(session.user_agent) || t('account.sessions.unknownDevice')
}

function hintFor(session) {
  const parts = []
  if (session.ip_address) parts.push(session.ip_address)
  const lastSeen = session.last_used_at || session.created_at
  if (lastSeen) {
    parts.push(t('account.sessions.lastUsed', { time: relativeTime(lastSeen, locale.value) }))
  }
  if (session.impersonated_by?.full_name) {
    parts.push(t('account.sessions.impersonatedBy', { name: session.impersonated_by.full_name }))
  }
  return parts.join(' · ')
}

async function load() {
  loading.value = true
  try {
    sessions.value = await authService.listSessions()
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    loading.value = false
  }
}

async function endOne(session) {
  ending.value = session.id
  try {
    await authService.endSession(session.id)
    toast.success(t('account.sessions.ended'))
    await load()
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    ending.value = ''
  }
}

async function endOthers() {
  confirmOthers.value = false
  endingOthers.value = true
  try {
    const count = await authService.logoutAll({ keepCurrent: true })
    toast.success(t('account.sessions.endedMany', { count }))
    await load()
  } catch (error) {
    toast.error(describeApiError(error))
  } finally {
    endingOthers.value = false
  }
}

onMounted(load)
</script>

<style scoped>
.sc__control {
  display: flex;
  justify-content: flex-end;
}

.sc__current {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 12px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 35%, transparent);
  color: var(--ot-brand-500);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.sc__pulse {
  position: relative;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-success);
}

.sc__pulse::after {
  content: '';
  position: absolute;
  inset: -4px;
  border-radius: 50%;
  border: 2px solid var(--ot-success);
  animation: sc-pulse 1.8s var(--ot-ease-out) infinite;
}

.sc__ok {
  font-size: 20px;
  color: var(--ot-success);
}

@keyframes sc-pulse {
  from {
    transform: scale(0.6);
    opacity: 0.9;
  }
  to {
    transform: scale(1.6);
    opacity: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sc__pulse::after {
    animation: none;
  }
}
</style>
