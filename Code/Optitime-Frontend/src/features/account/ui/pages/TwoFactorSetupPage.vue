<template>
  <AuthShell long>
    <div class="auth-form">
      <p v-if="authStore.twoFactorSetupRequired" class="ot-note">
        <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
        {{ t('account.twoFactor.setupSubtitle') }}
      </p>
      <TwoFactorSetupFlow title-tag="h1" @done="finish">
        <template #else>
          <button type="button" class="ot-link" @click="signOut">
            {{ t('account.password.signOut') }}
          </button>
        </template>
      </TwoFactorSetupFlow>
    </div>
  </AuthShell>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { useSecurityStep } from '@/features/account/model/composables/useSecurityStep'
import TwoFactorSetupFlow from '@/features/account/ui/components/TwoFactorSetupFlow.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'
import { useAuthStore } from '@/store/auth.store'

const { t } = useI18n()
const toast = useToast()
const authStore = useAuthStore()
const { goOn, signOut } = useSecurityStep()

async function finish() {
  toast.success(t('account.twoFactor.enabled'))
  await goOn()
}
</script>
