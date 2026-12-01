<template>
  <AuthShell>
    <div class="cp">
      <header class="cp__head">
        <span class="cp__badge">
          <i class="bi bi-key-fill" aria-hidden="true"></i>
          {{ t('account.password.badge') }}
        </span>
        <h2 class="cp__title">
          {{ forced ? t('account.password.forcedTitle') : t('account.password.title') }}
        </h2>
        <p class="cp__subtitle">
          {{ forced ? t('account.password.forcedSubtitle') : t('account.password.subtitle') }}
        </p>
      </header>

      <transition name="alert">
        <div v-if="formError" class="cp__alert" role="alert">
          <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
          <span>{{ formError }}</span>
        </div>
      </transition>

      <form class="cp__form" novalidate @submit.prevent="submit">
        <AuthInput
          v-model="form.current"
          autocomplete="current-password"
          :disabled="busy"
          :error="errors.current"
          :focused="focused === 'current'"
          icon="bi bi-lock"
          input-id="cp-current"
          :input-type="reveal ? 'text' : 'password'"
          :label="t('account.password.current')"
          revealable
          :revealed="reveal"
          @focus="focused = 'current'"
          @blur="focused = ''"
          @toggle-visibility="reveal = !reveal"
        />
        <AuthInput
          v-model="form.next"
          autocomplete="new-password"
          :disabled="busy"
          :error="errors.next"
          :focused="focused === 'next'"
          icon="bi bi-shield-lock"
          input-id="cp-next"
          :input-type="reveal ? 'text' : 'password'"
          :label="t('account.password.next')"
          @focus="focused = 'next'"
          @blur="focused = ''"
        />
        <PasswordRules :value="form.next" />
        <AuthInput
          v-model="form.confirm"
          autocomplete="new-password"
          :disabled="busy"
          :error="errors.confirm"
          :focused="focused === 'confirm'"
          icon="bi bi-check2-square"
          input-id="cp-confirm"
          :input-type="reveal ? 'text' : 'password'"
          :label="t('account.password.confirm')"
          @focus="focused = 'confirm'"
          @blur="focused = ''"
        />

        <AuthButton
          block
          type="submit"
          icon="bi bi-check2-circle"
          :loading="busy"
          :loading-label="t('account.password.saving')"
        >
          {{ t('account.password.submit') }}
        </AuthButton>

        <div class="cp__alt">
          <AuthButton v-if="!forced" variant="link" type="button" @click="goBack">
            {{ t('account.twoFactor.back') }}
          </AuthButton>
          <AuthButton variant="link" type="button" @click="signOut">
            {{ t('account.password.signOut') }}
          </AuthButton>
        </div>
      </form>
    </div>
  </AuthShell>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { passwordProblem } from '@/features/account/lib/passwordRules'
import PasswordRules from '@/features/account/ui/components/PasswordRules.vue'
import AuthButton from '@/features/auth/ui/components/AuthButton.vue'
import AuthInput from '@/features/auth/ui/components/AuthInput.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'
import { apiFieldErrors, describeApiError } from '@/lib/apiErrors'
import { landingAfterSignIn } from '@/lib/authLanding'
import { useAuthStore } from '@/store/auth.store'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()
const toast = useToast()
const authStore = useAuthStore()

/** Held here by the server, or here of their own accord. */
const forced = computed(() => authStore.mustChangePassword)

const form = reactive({ current: '', next: '', confirm: '' })
const errors = reactive({ current: '', next: '', confirm: '' })
const formError = ref('')
const busy = ref(false)
const reveal = ref(false)
const focused = ref('')

function redirectTarget() {
  const redirect = route.query.redirect
  return typeof redirect === 'string' && redirect.startsWith('/') ? redirect : '/dashboard'
}

function validate() {
  errors.current = form.current ? '' : t('account.password.errors.currentRequired')
  const problem = passwordProblem(form.next, { current: form.current })
  errors.next = problem && problem !== 'account.password.errors.mismatch' ? t(problem) : ''
  errors.confirm =
    !errors.next && form.confirm !== form.next ? t('account.password.errors.mismatch') : ''
  return !errors.current && !errors.next && !errors.confirm
}

async function submit() {
  formError.value = ''
  if (!validate()) return
  busy.value = true
  try {
    await authStore.changePassword({ currentPassword: form.current, password: form.next })
    toast.success(t('account.password.success'))
    await router.replace(landingAfterSignIn(authStore, redirectTarget()))
  } catch (error) {
    const fields = apiFieldErrors(error)
    errors.current = fields.current_password ?? ''
    errors.next = fields.password ?? ''
    formError.value = errors.current || errors.next ? '' : describeApiError(error)
  } finally {
    busy.value = false
  }
}

function goBack() {
  router.back()
}

async function signOut() {
  await authStore.logout()
  await router.replace({ name: 'login' })
}
</script>

<style scoped>
.cp {
  display: grid;
  gap: var(--ot-s-5);
}

.cp__head {
  animation: cp-in 620ms var(--ot-ease-out) both 300ms;
}

.cp__badge {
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

.cp__title {
  margin: 0 0 6px;
  font-size: var(--ot-t-xl);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.cp__subtitle {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.cp__alert {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  padding: 13px 16px;
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--ot-danger) 12%, #ffffff);
  border: 1px solid color-mix(in srgb, var(--ot-danger) 45%, transparent);
  color: #b91c1c;
  font-size: var(--ot-t-sm);
  font-weight: 600;
}

.cp__form {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
  animation: cp-in 620ms var(--ot-ease-out) both 420ms;
}

.cp__alt {
  display: flex;
  justify-content: space-between;
  gap: var(--ot-s-3);
}

.cp__alt > :only-child {
  margin-inline-start: auto;
}

.alert-enter-active,
.alert-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.alert-enter-from,
.alert-leave-to {
  opacity: 0;
  transform: translateY(-8px);
}

@keyframes cp-in {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .cp__head,
  .cp__form {
    animation: none;
  }
}
</style>
