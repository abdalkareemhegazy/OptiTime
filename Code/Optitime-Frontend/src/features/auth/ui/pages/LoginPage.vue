<template>
  <AuthShell :busy="isLoading">
    <Transition name="auth-step" mode="out-in">
      <!-- Step one: who you are -->
      <div v-if="step === 'credentials'" key="credentials" class="auth-form">
        <AuthHead :title="t(`${KEY}.welcomeTitle`)" :text="t(`${KEY}.welcomeSubtitle`)" />

        <p v-if="errors.form" class="ot-note is-danger" role="alert">
          <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ errors.form }}
        </p>
        <p v-else-if="reasonNotice" class="ot-note" role="status">
          <i class="bi bi-info-circle-fill" aria-hidden="true"></i>{{ reasonNotice }}
        </p>

        <form class="auth-form__fields" novalidate @submit.prevent="handleLogin">
          <AppTextField
            v-model="form.identifier"
            large
            ltr
            autocapitalize="none"
            autocomplete="username"
            :disabled="isLoading"
            :error="errors.identifier"
            icon="bi bi-person-badge"
            :label="t(`${KEY}.identifierLabel`)"
            :placeholder="t(`${KEY}.identifierPlaceholder`)"
            spellcheck="false"
            @blur="checkWritten('identifier')"
          />
          <AppTextField
            v-model="form.password"
            large
            ltr
            autocomplete="current-password"
            :disabled="isLoading"
            :error="errors.password"
            icon="bi bi-lock"
            :label="t(`${KEY}.passwordLabel`)"
            :placeholder="t(`${KEY}.passwordPlaceholder`)"
            type="password"
          >
            <template #aside>
              <RouterLink
                class="ot-link"
                :to="{ name: 'forgot-password-email', query: route.query }"
              >
                {{ t(`${KEY}.forgotPassword`) }}
              </RouterLink>
            </template>
          </AppTextField>

          <AppButton
            arrow
            block
            :loading="isLoading"
            :loading-label="t(`${KEY}.verifying`)"
            size="large"
            type="submit"
            variant="primary"
          >
            {{ t(`${KEY}.login`) }}
          </AppButton>
        </form>
      </div>

      <!-- Step two: prove it with the authenticator -->
      <div v-else key="two-factor" class="auth-form">
        <AuthHead
          :badge="t(`${KEY}.twoFactor.badge`)"
          :title="t(`${KEY}.twoFactor.title`)"
          :text="t(`${KEY}.twoFactor.${twoFactor.useRecovery ? 'recoverySubtitle' : 'subtitle'}`)"
        />

        <p v-if="errors.form" class="ot-note is-danger" role="alert">
          <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ errors.form }}
        </p>

        <form class="auth-form__fields" novalidate @submit.prevent="handleVerify">
          <AppTextField
            v-if="twoFactor.useRecovery"
            v-model="twoFactor.code"
            large
            ltr
            :disabled="isLoading || secondsLeft === 0"
            :error="errors.code"
            icon="bi bi-key"
            :label="t(`${KEY}.twoFactor.recoveryLabel`)"
            :maxlength="11"
            placeholder="XXXXX-XXXXX"
          />
          <CodeInput
            v-else
            v-model="twoFactor.code"
            autofocus
            :disabled="isLoading || secondsLeft === 0"
            :error="errors.code"
            input-id="login-code"
            :label="t(`${KEY}.twoFactor.codeLabel`)"
            @complete="handleVerify"
          />

          <p class="login__timer" :class="{ 'is-low': secondsLeft <= 30 }">
            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
            {{ t(`${KEY}.twoFactor.expiresIn`, { time: timeLeft }) }}
          </p>

          <AppButton
            block
            :disabled="secondsLeft === 0"
            :loading="isLoading"
            :loading-label="t(`${KEY}.verifying`)"
            size="large"
            type="submit"
            variant="primary"
          >
            {{ t(`${KEY}.twoFactor.verify`) }}
          </AppButton>
        </form>

        <div class="auth-form__else">
          <button type="button" class="ot-link" :disabled="isLoading" @click="toggleRecovery">
            {{ t(`${KEY}.twoFactor.${twoFactor.useRecovery ? 'useApp' : 'useRecovery'}`) }}
          </button>
          <button type="button" class="ot-link" :disabled="isLoading" @click="backToCredentials()">
            {{ t(`${KEY}.twoFactor.back`) }}
          </button>
        </div>
      </div>
    </Transition>
  </AuthShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import CodeInput from '@/features/account/ui/components/CodeInput.vue'
import { useLoginForm } from '@/features/auth/model/composables/useLoginForm'
import AuthHead from '@/features/auth/ui/components/AuthHead.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'

const KEY = 'pages.login'
const { t } = useI18n()
const route = useRoute()

const {
  form,
  errors,
  step,
  twoFactor,
  secondsLeft,
  reasonNotice,
  isLoading,
  handleLogin,
  handleVerify,
  toggleRecovery,
  backToCredentials,
  checkWritten,
} = useLoginForm()

const timeLeft = computed(() => {
  const seconds = String(secondsLeft.value % 60).padStart(2, '0')
  return `${Math.floor(secondsLeft.value / 60)}:${seconds}`
})
</script>

<style scoped>
.login__timer {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.login__timer.is-low {
  color: var(--ot-danger);
}
</style>
