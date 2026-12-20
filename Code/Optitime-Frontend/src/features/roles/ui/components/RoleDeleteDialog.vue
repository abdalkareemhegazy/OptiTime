<template>
  <AppAskDialog
    :open="Boolean(view)"
    :blocked="blocked"
    :icon="blocked ? 'bi bi-shield-lock-fill' : 'bi bi-trash3-fill'"
    :title="blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { role: view?.name })"
    :name="view?.name"
    :code="view?.role.code"
    :text="text"
    :busy="busy"
    :error="error"
    :cancel-label="blocked ? t(`${KEY}.close`) : t(`${KEY}.cancel`)"
    :confirm-label="busy ? t(`${KEY}.deleting`) : t(`${KEY}.confirm`)"
    @cancel="$emit('cancel')"
    @confirm="$emit('confirm')"
  >
    <template #emblem>
      <RoleEmblem :color="view.color" :icon="view.icon" :initials="view.initials" size="sm" />
    </template>
  </AppAskDialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import RoleEmblem from '@/features/roles/ui/components/RoleEmblem.vue'

const KEY = 'pages.rolesManagement.deleteDialog'

const props = defineProps({
  /** The role view to delete; the dialog is open while this is set. */
  view: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

defineEmits(['confirm', 'cancel'])

const { t } = useI18n()

const blocked = computed(() => Boolean(props.view?.deleteBlock))

const text = computed(() => {
  if (props.view?.deleteBlock === 'system') return t(`${KEY}.blockedSystem`)
  if (props.view?.deleteBlock === 'members')
    return t(`${KEY}.blockedMembers`, { count: props.view.role.users_count })
  return t(`${KEY}.text`)
})
</script>
