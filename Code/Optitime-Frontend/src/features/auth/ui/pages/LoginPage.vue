<template>
  <AuthShell>
    <div class="login">
      <transition name="swap" mode="out-in">
        <!-- Step one: who you are -->
        <div v-if="step === 'credentials'" key="credentials" class="login__step">
          <header class="login__head">
            <h2 class="login__title">{{ t('pages.login.welcomeTitle') }}</h2>
            <p class="login__subtitle">{{ t('pages.login.welcomeSubtitle') }}</p>
          </header>

          <transition name="alert">
            <div v-if="reasonNotice && !errors.form" class="login__notice" role="status">
              <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
              <span>{{ reasonNotice }}</span>
            </div>
          </transition>

          <transition name="alert">
            <div v-if="errors.form" class="login__alert" role="alert">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              <span>{{ errors.form }}</span>
            </div>
          </transition>

          <form class="login__form" novalidate @submit.prevent="handleLogin">
            <div class="login__fields">
              <div class="login__field" style="--i: 0">
                <AuthInput
                  v-model="form.identifier"
                  autocomplete="username"
                  :disabled="isLoading"
                  :error="errors.identifier"
                  :focused="focusedField === 'identifier'"
                  icon="bi bi-person-badge"
                  input-id="login-identifier"
                  input-dir="ltr"
                  :label="t('pages.login.identifierLabel')"
                  :placeholder="t('pages.login.identifierPlaceholder')"
                  @blur="handleFieldBlur('identifier')"
                  @focus="setFocusedField('identifier')"
                />
                <p class="login__hint">{{ t('pages.login.identifierHint') }}</p>
              </div>

              <div class="login__field" style="--i: 1">
                <AuthInput
                  v-model="form.password"
                  autocomplete="current-password"
                  :disabled="isLoading"
                  :error="errors.password"
                  :focused="focusedField === 'password'"
                  icon="bi bi-lock"
                  input-id="login-password"
                  :input-type="showPassword ? 'text' : 'password'"
                  :label="t('pages.login.passwordLabel')"
                  :placeholder="t('pages.login.passwordPlaceholder')"
                  revealable
                  :revealed="showPassword"
                  @blur="handleFieldBlur('password')"
                  @focus="setFocusedField('password')"
                  @toggle-visibility="togglePassword"
                />
              </div>
            </div>

            <div class="login__meta" style="--i: 2">
              <AuthButton variant="link" type="button" @click="goToForgotPassword">
                {{ t('pages.login.forgotPassword') }}
              </AuthButton>
            </div>

            <div class="login__submit" style="--i: 3">
              <AuthButton
                block
                :disabled="isLoading"
                icon="bi bi-arrow-right-circle-fill"
                :loading="isLoginLoading"
                :loading-label="t('pages.login.verifying')"
                type="submit"
              >
                {{ t('pages.login.login') }}
              </AuthButton>
            </div>
          </form>

          <template v-if="showDemoRoles">
            <div class="login__divider" style="--i: 4">
              <span>{{ t('pages.login.quickDemo') }}</span>
            </div>

            <div class="login__roles" style="--i: 5">
              <DemoRoleChip
                v-for="role in demoRoles"
                :key="role.value"
                :disabled="isLoading"
                :loading="isRoleLoading(role.value)"
                :role="role"
                @select="loginAsDemoRole"
              />
            </div>
          </template>
        </div>

        <!-- Step two: prove it with the authenticator -->
        <div v-else key="two-factor" class="login__step">
          <header class="login__head">
            <span class="login__badge">
              <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
              {{ t('pages.login.twoFactor.badge') }}
            </span>
            <h2 class="login__title">{{ t('pages.login.twoFactor.title') }}</h2>
            <p class="login__subtitle">
              {{
                twoFactor.useRecovery
                  ? t('pages.login.twoFactor.recoverySubtitle')
                  : t('pages.login.twoFactor.subtitle')
              }}
            </p>
          </header>

          <transition name="alert">
            <div v-if="errors.form" class="login__alert" role="alert">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              <span>{{ errors.form }}</span>
            </div>
          </transition>

          <form class="login__form" novalidate @submit.prevent="handleVerify">
            <div class="login__field" style="--i: 0">
              <AuthInput
                v-model="twoFactor.code"
                :autocomplete="twoFactor.useRecovery ? 'off' : 'one-time-code'"
                :disabled="isLoading || secondsLeft === 0"
                :error="errors.code"
                :focused="focusedField === 'code'"
                :icon="twoFactor.useRecovery ? 'bi bi-key' : 'bi bi-123'"
                input-id="login-code"
                input-dir="ltr"
                :input-mode="twoFactor.useRecovery ? 'text' : 'numeric'"
                :max-length="twoFactor.useRecovery ? 11 : 6"
                :label="
                  twoFactor.useRecovery
                    ? t('pages.login.twoFactor.recoveryLabel')
                    : t('pages.login.twoFactor.codeLabel')
                "
                :placeholder="twoFactor.useRecovery ? 'XXXXX-XXXXX' : '000000'"
                @blur="setFocusedField('')"
                @focus="setFocusedField('code')"
              />
            </div>

            <p class="login__timer" :class="{ 'is-low': secondsLeft <= 30 }" aria-live="polite">
              <i class="bi bi-hourglass-split" aria-hidden="true"></i>
              {{ t('pages.login.twoFactor.expiresIn', { time: timeLeft }) }}
            </p>

            <div class="login__submit" style="--i: 1">
              <AuthButton
                block
                :disabled="isLoading || secondsLeft === 0"
                icon="bi bi-shield-check"
                :loading="isVerifying"
                :loading-label="t('pages.login.verifying')"
                type="submit"
              >
                {{ t('pages.login.twoFactor.verify') }}
              </AuthButton>
            </div>

            <div class="login__alt" style="--i: 2">
              <AuthButton
                variant="link"
                type="button"
                :disabled="isLoading"
                @click="toggleRecovery"
              >
                {{
                  twoFactor.useRecovery
                    ? t('pages.login.twoFactor.useApp')
                    : t('pages.login.twoFactor.useRecovery')
                }}
              </AuthButton>
              <AuthButton
                variant="link"
                type="button"
                :disabled="isLoading"
                @click="backToCredentials()"
              >
                {{ t('pages.login.twoFactor.back') }}
              </AuthButton>
            </div>
          </form>
        </div>
      </transition>
    </div>
  </AuthShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { authService } from '@/features/auth/api/auth.service'
import { useLoginForm } from '@/features/auth/model/composables/useLoginForm'
import { useLoginPageContent } from '@/features/auth/model/composables/useLoginPageContent'
import AuthButton from '@/features/auth/ui/components/AuthButton.vue'
import AuthInput from '@/features/auth/ui/components/AuthInput.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'
import DemoRoleChip from '@/features/auth/ui/components/DemoRoleChip.vue'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()

const { demoRoles } = useLoginPageContent()
const showDemoRoles = computed(() => authService.isDemoMode())

const {
  form,
  errors,
  step,
  twoFactor,
  secondsLeft,
  reasonNotice,
  focusedField,
  showPassword,
  isLoading,
  isLoginLoading,
  isVerifying,
  handleLogin,
  handleVerify,
  toggleRecovery,
  backToCredentials,
  loginAsDemoRole,
  isRoleLoading,
  setFocusedField,
  handleFieldBlur,
  togglePassword,
} = useLoginForm()

const timeLeft = computed(() => {
  const minutes = Math.floor(secondsLeft.value / 60)
  const seconds = String(secondsLeft.value % 60).padStart(2, '0')
  return minutes + ':' + seconds
})

function goToForgotPassword() {
  router.push({ name: 'forgot-password-email', query: route.query })
}
</script>

<style scoped>
.login {
  display: flex;
  flex-direction: column;
}

/* ---- Heading ----------------------------------------------------------- */

.login__head {
  margin-bottom: var(--ot-s-6);
  animation: field-in 620ms var(--ot-ease-out) both 340ms;
}

.login__title {
  margin: 0 0 6px;
  font-size: var(--ot-t-xl);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.login__subtitle {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

/* ---- Alert -------------------------------------------------------------- */

.login__alert {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  margin-bottom: var(--ot-s-5);
  padding: 13px 16px;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-danger) 12%, #ffffff);
  border: 1px solid color-mix(in srgb, var(--ot-danger) 45%, transparent);
  color: #b91c1c;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.login__alert i {
  font-size: 16px;
  flex-shrink: 0;
}

.alert-enter-active,
.alert-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out),
    margin var(--ot-d-base) var(--ot-ease);
}

.alert-enter-from,
.alert-leave-to {
  opacity: 0;
  transform: translateY(-8px) scale(0.98);
}

/* ---- Notices ------------------------------------------------------------ */

.login__notice {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  margin-bottom: var(--ot-s-5);
  padding: 13px 16px;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-brand-500) 10%, transparent);
  border: 1px solid color-mix(in srgb, var(--ot-brand-500) 35%, transparent);
  color: var(--ot-text);
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.login__notice i {
  color: var(--ot-brand-500);
  flex-shrink: 0;
}

.login__hint {
  margin: 6px 4px 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* ---- Second step -------------------------------------------------------- */

.login__badge {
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

.login__timer {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: var(--ot-s-3) 4px var(--ot-s-4);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  font-variant-numeric: tabular-nums;
}

.login__timer.is-low {
  color: var(--ot-danger);
}

.login__alt {
  display: flex;
  justify-content: space-between;
  gap: var(--ot-s-3);
  margin-top: var(--ot-s-4);
  animation: field-in 620ms var(--ot-ease-out) both calc(400ms + var(--i) * 90ms);
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity 260ms var(--ot-ease),
    transform 320ms var(--ot-ease-out);
}

.swap-enter-from {
  opacity: 0;
  transform: translateX(18px);
}

.swap-leave-to {
  opacity: 0;
  transform: translateX(-18px);
}

html[dir='rtl'] .swap-enter-from {
  transform: translateX(-18px);
}

html[dir='rtl'] .swap-leave-to {
  transform: translateX(18px);
}

/* ---- Form --------------------------------------------------------------- */

.login__fields {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

.login__field,
.login__meta,
.login__submit,
.login__divider,
.login__roles {
  animation: field-in 620ms var(--ot-ease-out) both calc(400ms + var(--i) * 90ms);
}

@keyframes field-in {
  0% {
    opacity: 0;
    transform: translateY(14px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

.login__meta {
  display: flex;
  justify-content: flex-end;
  margin: var(--ot-s-3) 0 var(--ot-s-5);
}

/* ---- Demo roles ---------------------------------------------------------- */

.login__divider {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  margin: var(--ot-s-5) 0 var(--ot-s-4);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.login__divider::before,
.login__divider::after {
  content: '';
  flex: 1;
  height: 1px;
  background: linear-gradient(90deg, transparent, var(--ot-border-strong), transparent);
}

.login__roles {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--ot-s-2);
}

@media (max-width: 400px) {
  .login__roles {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* Short viewports: tighten so the column never scrolls. */
@media (max-height: 720px) {
  .login__head {
    margin-bottom: var(--ot-s-4);
  }

  .login__fields {
    gap: var(--ot-s-3);
  }

  .login__meta {
    margin: var(--ot-s-2) 0 var(--ot-s-4);
  }
}

@media (prefers-reduced-motion: reduce) {
  .login__head,
  .login__field,
  .login__meta,
  .login__submit,
  .login__divider,
  .login__roles,
  .login__alt {
    animation: none;
  }

  .swap-enter-active,
  .swap-leave-active {
    transition: none;
  }
}
</style>
