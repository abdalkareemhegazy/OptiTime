<template>
  <ErrorScene
    code="403"
    :eyebrow="t('errorPages.forbidden.eyebrow')"
    :message="message"
    :title="t('errorPages.forbidden.title')"
    tone="warning"
  >
    <template #details>
      <p v-if="fromPath" class="scene__fact">
        {{ t('errorPages.forbidden.asked') }} <code dir="ltr">{{ fromPath }}</code>
      </p>

      <!-- Another role this account holds does open the page -->
      <div v-if="otherRoles.length" class="scene__roles">
        <p>{{ t('errorPages.forbidden.switchLead') }}</p>
        <AppButton
          v-for="role in otherRoles"
          :key="role.key"
          icon="bi bi-person-badge"
          @click="switchTo(role)"
        >
          {{ t('errorPages.forbidden.switchTo', { role: roleName(role) }) }}
        </AppButton>
      </div>
    </template>

    <template #actions>
      <AppButton v-if="canGoBack" icon="bi bi-arrow-counterclockwise" @click="router.back()">
        {{ t('errorPages.actions.back') }}
      </AppButton>
      <AppButton v-if="authStore.user" icon="bi bi-grid-1x2" variant="primary" @click="goHome">
        {{ t('errorPages.actions.dashboard') }}
      </AppButton>
      <AppButton v-else icon="bi bi-box-arrow-in-right" variant="primary" @click="signIn">
        {{ t('errorPages.actions.signIn') }}
      </AppButton>
    </template>
  </ErrorScene>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import ErrorScene from '@/features/errors/ui/components/ErrorScene.vue'
import { roleName } from '@/lib/roleLabels'
import { useAuthStore } from '@/store/auth.store'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const toast = useToast()
const authStore = useAuthStore()

const fromPath = computed(() =>
  typeof route.query.from === 'string' && route.query.from.startsWith('/') ? route.query.from : '',
)

/** What the page that was refused asks for. */
const required = computed(() => {
  if (!fromPath.value) return []
  try {
    return router.resolve(fromPath.value).meta?.requiredPermissions ?? []
  } catch {
    return []
  }
})

const otherRoles = computed(() => {
  if (!required.value.length) return []
  const active = authStore.activeRole?.key
  return authStore.roles.filter(
    (role) =>
      role.key !== active &&
      (role.permissions ?? []).some((permission) => required.value.includes(permission)),
  )
})

const message = computed(() => {
  const active = authStore.activeRole
  return active
    ? t('errorPages.forbidden.messageRole', { role: roleName(active) })
    : t('errorPages.forbidden.message')
})

const canGoBack = computed(() => typeof window !== 'undefined' && window.history.length > 1)

function switchTo(role) {
  if (!authStore.switchRole(role.key)) return
  toast.success(t('account.roleSwitcher.switched', { role: roleName(role) }))
  router.replace(fromPath.value || { name: 'dashboard' })
}

function goHome() {
  router.replace({ name: 'dashboard' })
}

function signIn() {
  router.replace({ name: 'login', query: fromPath.value ? { redirect: fromPath.value } : {} })
}
</script>
