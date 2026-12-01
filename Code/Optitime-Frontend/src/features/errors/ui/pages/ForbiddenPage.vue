<template>
  <ErrorScene
    code="403"
    :eyebrow="t('errorPages.forbidden.eyebrow')"
    :message="message"
    :title="t('errorPages.forbidden.title')"
    tone="amber"
  >
    <template #details>
      <div v-if="fromPath" class="ep-path">
        <span class="ep-path__label">{{ t('errorPages.forbidden.asked') }}</span>
        <code dir="ltr">{{ fromPath }}</code>
      </div>

      <!-- Another role this account holds does open the page -->
      <div v-if="otherRoles.length" class="ep-roles">
        <p class="ep-roles__lead">{{ t('errorPages.forbidden.switchLead') }}</p>
        <div class="ep-roles__list">
          <button
            v-for="role in otherRoles"
            :key="role.key"
            type="button"
            class="ep-role"
            @click="switchTo(role)"
          >
            <span class="ep-role__dot" :style="{ background: role.color || '#6d5efc' }"></span>
            {{ t('errorPages.forbidden.switchTo', { role: roleName(role) }) }}
          </button>
        </div>
      </div>
    </template>

    <template #actions>
      <AppActionButton
        v-if="canGoBack"
        icon="bi bi-arrow-counterclockwise"
        variant="ghost"
        @click="router.back()"
      >
        {{ t('errorPages.actions.back') }}
      </AppActionButton>
      <AppActionButton
        v-if="authStore.user"
        icon="bi bi-grid-1x2"
        variant="primary"
        @click="goHome"
      >
        {{ t('errorPages.actions.dashboard') }}
      </AppActionButton>
      <AppActionButton v-else icon="bi bi-box-arrow-in-right" variant="primary" @click="signIn">
        {{ t('errorPages.actions.signIn') }}
      </AppActionButton>
    </template>
  </ErrorScene>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import ErrorScene from '@/features/errors/ui/components/ErrorScene.vue'
import { roleName } from '@/lib/roleLabels'
import { useAuthStore } from '@/store/auth.store'
import './errorPages.css'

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
