<template>
  <AuthShell long>
    <div class="auth-form">
      <AuthHead
        :badge="t(`${KEY}.badge`)"
        badge-icon="bi bi-key-fill"
        :title="t(`${KEY}.${forced ? 'forcedTitle' : 'title'}`)"
        :text="t(`${KEY}.${forced ? 'forcedSubtitle' : 'subtitle'}`)"
      />

      <p v-if="errors.form" class="ot-note is-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ errors.form }}
      </p>

      <form class="auth-form__fields" novalidate @submit.prevent="submit">
        <AppTextField
          v-model="form.current"
          large
          ltr
          autocomplete="current-password"
          :disabled="busy"
          :error="errors.current"
          icon="bi bi-lock"
          :label="t(`${KEY}.current`)"
          type="password"
        />
        <AppTextField
          v-model="form.next"
          large
          ltr
          autocomplete="new-password"
          :disabled="busy"
          :error="errors.next"
          icon="bi bi-shield-lock"
          :label="t(`${KEY}.next`)"
          type="password"
        />
        <PasswordRules :value="form.next" />
        <AppTextField
          v-model="form.confirm"
          large
          ltr
          autocomplete="new-password"
          :disabled="busy"
          :error="errors.confirm"
          icon="bi bi-check2-square"
          :label="t(`${KEY}.confirm`)"
          type="password"
        />

        <AppButton
          block
          :loading="busy"
          :loading-label="t(`${KEY}.saving`)"
          size="large"
          type="submit"
          variant="primary"
        >
          {{ t(`${KEY}.submit`) }}
        </AppButton>
      </form>

      <div class="auth-form__else">
        <button v-if="!forced" type="button" class="ot-link" @click="router.back()">
          {{ t('account.twoFactor.back') }}
        </button>
        <button type="button" class="ot-link" @click="signOut">{{ t(`${KEY}.signOut`) }}</button>
      </div>
    </div>
  </AuthShell>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { passwordProblem } from '@/features/account/lib/passwordRules'
import { useSecurityStep } from '@/features/account/model/composables/useSecurityStep'
import PasswordRules from '@/features/account/ui/components/PasswordRules.vue'
import AuthHead from '@/features/auth/ui/components/AuthHead.vue'
import AuthShell from '@/features/auth/ui/components/AuthShell.vue'
import { apiFieldErrors, describeApiError } from '@/lib/apiErrors'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'account.password'
const { t } = useI18n()
const router = useRouter()
const toast = useToast()
const authStore = useAuthStore()
const { goOn, signOut } = useSecurityStep()

/** Held here by the server, or here of their own accord. */
const forced = computed(() => authStore.mustChangePassword)

const form = reactive({ current: '', next: '', confirm: '' })
const errors = reactive({ current: '', next: '', confirm: '', form: '' })
const busy = ref(false)

// A field being put right stops being wrong.
for (const field of Object.keys(form)) {
  watch(
    () => form[field],
    () => (errors[field] = ''),
  )
}

function validate() {
  errors.current = form.current ? '' : t(`${KEY}.errors.currentRequired`)
  errors.next = passwordProblem(t, form.next, form.current)
  errors.confirm = !errors.next && form.confirm !== form.next ? t(`${KEY}.errors.mismatch`) : ''
  return !errors.current && !errors.next && !errors.confirm
}

async function submit() {
  errors.form = ''
  if (busy.value || !validate()) return
  busy.value = true
  try {
    await authStore.changePassword({ currentPassword: form.current, password: form.next })
    toast.success(t(`${KEY}.success`))
    await goOn()
  } catch (error) {
    const fields = apiFieldErrors(error)
    errors.current = fields.current_password ?? ''
    errors.next = fields.password ?? ''
    errors.form = errors.current || errors.next ? '' : describeApiError(error)
  } finally {
    busy.value = false
  }
}
</script>
