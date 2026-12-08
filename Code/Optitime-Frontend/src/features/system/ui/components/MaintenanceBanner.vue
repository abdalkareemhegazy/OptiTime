<template>
  <transition name="mb">
    <div v-if="visible" class="mb" :class="`mb--${kind}`" role="status">
      <span class="mb__icon" aria-hidden="true">
        <i :class="kind === 'active' ? 'bi bi-cone-striped' : 'bi bi-calendar-event'"></i>
      </span>
      <span class="mb__text">
        <strong>{{ headline }}</strong>
        <small v-if="detail">{{ detail }}</small>
      </span>
      <RouterLink
        v-if="canManage"
        class="mb__link"
        :to="{ name: 'system-settings', hash: '#maintenance' }"
      >
        {{ t(`${KEY}.manage`) }}
      </RouterLink>
      <button
        v-else
        type="button"
        class="mb__close"
        :aria-label="t(`${KEY}.dismiss`)"
        @click="dismissed = key"
      >
        <i class="bi bi-x-lg" aria-hidden="true"></i>
      </button>
    </div>
  </transition>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { formatDateTime } from '@/lib/formatBytes'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'system.banner'

const { t, locale } = useI18n()
const statusStore = useSystemStatusStore()
const authStore = useAuthStore()
const dismissed = ref('')

/**
 * Two things worth a line above every screen: a maintenance window that is
 * coming (so work is saved before it), and — for the people who can still
 * work through it — that the system is closed to everybody else right now.
 */
const kind = computed(() =>
  statusStore.maintenanceActive ? 'active' : statusStore.maintenanceScheduled ? 'scheduled' : '',
)

const canManage = computed(() => authStore.hasPermission('settings.manage'))

/** A dismissal lasts until the window changes. */
const key = computed(
  () =>
    `${kind.value}|${statusStore.maintenance.starts_at ?? ''}|${statusStore.maintenance.ends_at ?? ''}`,
)

const visible = computed(() => Boolean(kind.value) && dismissed.value !== key.value)

const headline = computed(() => {
  const m = statusStore.maintenance
  if (kind.value === 'active') return t(`${KEY}.active`)
  return t(`${KEY}.scheduled`, { at: formatDateTime(m.starts_at, locale.value) })
})

const detail = computed(() => {
  const m = statusStore.maintenance
  const parts = []
  if (kind.value === 'active') parts.push(t(`${KEY}.activeDetail`))
  if (m.ends_at) parts.push(t(`${KEY}.until`, { at: formatDateTime(m.ends_at, locale.value) }))
  const message = statusStore.maintenanceMessage(locale.value)
  if (message && kind.value === 'scheduled') parts.push(message)
  return parts.join(' · ')
})
</script>

<style scoped>
.mb {
  --tone: #92400e;
  --tone-bg: linear-gradient(90deg, #fef3c7, #fde68a);

  display: flex;
  align-items: center;
  gap: 12px;
  padding: 9px 18px;
  background: var(--tone-bg);
  color: var(--tone);
  font-size: var(--ot-t-sm);
  box-shadow: inset 0 -1px 0 color-mix(in srgb, var(--tone) 18%, transparent);
}

.mb--active {
  --tone: #9f1239;
  --tone-bg: linear-gradient(90deg, #ffe4e6, #fecdd3);
}

.mb__icon {
  display: grid;
  place-items: center;
  flex: none;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.6);
  animation: wobble 2.8s var(--ot-ease-in-out, ease-in-out) infinite;
}

@keyframes wobble {
  10%,
  30% {
    transform: rotate(-8deg);
  }
  20%,
  40% {
    transform: rotate(8deg);
  }
  50% {
    transform: none;
  }
}

.mb__text {
  display: grid;
  flex: 1;
  min-width: 0;
}

.mb__text strong {
  font-weight: 800;
}

.mb__text small {
  font-size: var(--ot-t-xs);
  opacity: 0.85;
}

.mb__link {
  flex: none;
  padding: 5px 12px;
  border-radius: var(--ot-r-pill);
  background: rgba(255, 255, 255, 0.7);
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: inherit;
  text-decoration: none;
}

.mb__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: inherit;
  cursor: pointer;
}

.mb__close:hover {
  background: rgba(255, 255, 255, 0.5);
}

.mb-enter-active,
.mb-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.mb-enter-from,
.mb-leave-to {
  opacity: 0;
  transform: translateY(-100%);
}

@media (prefers-reduced-motion: reduce) {
  .mb__icon {
    animation: none;
  }
}
</style>
