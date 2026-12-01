<template>
  <div class="ag">
    <section class="ag__block">
      <h3 class="ag__title">{{ t('pages.dashboard.general.roles') }}</h3>
      <ul class="ag__roles">
        <li
          v-for="(role, index) in authStore.roles"
          :key="role.assignmentId ?? role.key"
          class="ag__role"
          :class="{ 'is-active': role.key === authStore.roleKey }"
          :style="{ '--role': role.color, '--i': index }"
        >
          <span class="ag__swatch" aria-hidden="true"></span>
          <span class="ag__role-text">
            <strong>{{ roleName(role) }}</strong>
            <small>
              {{ scopeLabel(role) }}
              <template v-if="role.endsAt">
                · {{ t('account.roleSwitcher.until', { date: formatDay(role.endsAt) }) }}</template
              >
            </small>
          </span>
          <span v-if="role.key === authStore.roleKey" class="ag__badge">
            {{ t('account.roleSwitcher.active') }}
          </span>
        </li>
      </ul>
    </section>

    <section class="ag__block">
      <h3 class="ag__title">{{ t('pages.dashboard.general.security') }}</h3>
      <div class="ag__facts">
        <div class="ag__fact" :class="twoFactorOn ? 'is-good' : 'is-warn'">
          <i
            :class="twoFactorOn ? 'bi bi-shield-fill-check' : 'bi bi-shield-exclamation'"
            aria-hidden="true"
          ></i>
          <span>
            {{
              twoFactorOn
                ? t('pages.dashboard.general.twoFactorOn')
                : t('pages.dashboard.general.twoFactorOff')
            }}
          </span>
        </div>
        <div class="ag__fact">
          <i class="bi bi-clock-history" aria-hidden="true"></i>
          <span>
            {{ t('pages.dashboard.general.lastSignIn') }}:
            <strong>{{ lastSignIn }}</strong>
          </span>
        </div>
      </div>
      <RouterLink class="ag__link" :to="{ name: 'user-settings', hash: '#twoFactor' }">
        {{
          twoFactorOn ? t('pages.dashboard.general.manage') : t('pages.dashboard.general.enable')
        }}
        <i class="bi bi-arrow-right-short" aria-hidden="true"></i>
      </RouterLink>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { relativeTime } from '@/lib/relativeTime'
import { formatDay, roleName, scopeLabel } from '@/lib/roleLabels'
import { useAuthStore } from '@/store/auth.store'

/** The signed-in account at a glance: its roles and how it is protected. */
const { t, locale } = useI18n()
const authStore = useAuthStore()

const twoFactorOn = computed(() => Boolean(authStore.security.twoFactorEnabled))
const lastSignIn = computed(() => {
  const at = authStore.user?.last_login_at
  return at ? relativeTime(at, locale.value) : '—'
})
</script>

<style scoped>
.ag {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0;
}

.ag__block {
  display: grid;
  align-content: start;
  gap: 12px;
  padding: 4px 18px;
}

.ag__block + .ag__block {
  border-inline-start: 1px solid var(--ot-border-soft);
}

.ag__title {
  margin: 0;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.ag__roles {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ag__role {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 10px;
  border-radius: var(--ot-r-sm);
  animation: ag-in 420ms var(--ot-ease-out) both calc(var(--i) * 60ms);
}

.ag__role.is-active {
  background: color-mix(in srgb, var(--role) 9%, transparent);
}

.ag__swatch {
  width: 8px;
  height: 26px;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(180deg, var(--role), color-mix(in srgb, var(--role) 50%, #ffffff));
}

.ag__role-text {
  display: grid;
  flex: 1;
  min-width: 0;
}

.ag__role-text strong {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
}

.ag__role-text small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.ag__badge {
  padding: 3px 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--role) 16%, transparent);
  color: var(--role);
  font-size: 0.68rem;
  font-weight: 800;
  white-space: nowrap;
}

.ag__facts {
  display: grid;
  gap: 8px;
}

.ag__fact {
  display: flex;
  align-items: center;
  gap: 10px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.ag__fact i {
  font-size: 16px;
  color: var(--ot-text-faint);
}

.ag__fact.is-good i {
  color: var(--ot-success);
}

.ag__fact.is-warn i {
  color: var(--ot-warning);
}

.ag__fact strong {
  color: var(--ot-text);
}

.ag__link {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  justify-self: start;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-brand-500);
  text-decoration: none;
}

.ag__link:hover {
  text-decoration: underline;
}

html[dir='rtl'] .ag__link i {
  transform: scaleX(-1);
}

@keyframes ag-in {
  from {
    opacity: 0;
    transform: translateY(6px);
  }
}

@media (max-width: 720px) {
  .ag {
    grid-template-columns: minmax(0, 1fr);
    gap: 18px;
  }

  .ag__block + .ag__block {
    border-inline-start: none;
    border-top: 1px solid var(--ot-border-soft);
    padding-top: 18px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ag__role {
    animation: none;
  }
}
</style>
