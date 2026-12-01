<template>
  <AuthShell>
    <div class="setup">
      <header class="setup__head">
        <span class="setup__badge">
          <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
          {{
            authStore.twoFactorSetupRequired
              ? t('account.twoFactor.required')
              : t('account.password.badge')
          }}
        </span>
        <h2 class="setup__title">{{ t('account.twoFactor.setupTitle') }}</h2>
        <p class="setup__subtitle">
          {{
            authStore.twoFactorSetupRequired
              ? t('account.twoFactor.setupSubtitle')
              : t('account.twoFactor.subtitle')
          }}
        </p>
      </header>

      <TwoFactorSetupFlow variant="page" :email="authStore.user?.email || ''" @done="finish">
        <template #secondary>
          <AuthButton variant="link" type="button" @click="signOut">
            {{ t('account.password.signOut') }}
          </AuthButton>
        </template>
      </TwoFactorSetupFlow>
    </div>
  </AuthShell>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import TwoFactorSetupFlow from '@/features/account/ui/components/TwoFactorSetupFlow.vue'
import AuthButton from '@/features/auth/ui/components/AuthButton.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'
import { landingAfterSignIn } from '@/lib/authLanding'
import { useAuthStore } from '@/store/auth.store'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const toast = useToast()
const authStore = useAuthStore()

function redirectTarget() {
  const redirect = route.query.redirect
  return typeof redirect === 'string' && redirect.startsWith('/') ? redirect : '/dashboard'
}

async function finish() {
  toast.success(t('account.twoFactor.enabled'))
  await router.replace(landingAfterSignIn(authStore, redirectTarget()))
}

async function signOut() {
  await authStore.logout()
  await router.replace({ name: 'login' })
}
</script>

<style scoped>
.setup {
  display: grid;
  gap: var(--ot-s-5);
}

.setup__head {
  animation: setup-in 620ms var(--ot-ease-out) both 300ms;
}

.setup__badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-bottom: var(--ot-s-3);
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 14%, transparent);
  color: var(--ot-brand-500);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.setup__title {
  margin: 0 0 6px;
  font-size: var(--ot-t-xl);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.setup__subtitle {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

@keyframes setup-in {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .setup__head {
    animation: none;
  }
}
</style>
