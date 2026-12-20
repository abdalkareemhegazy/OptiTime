<template>
  <AppAskDialog
    :open="Boolean(target)"
    :blocked="blocked"
    :icon="blocked ? 'bi bi-shield-exclamation' : 'bi bi-person-x-fill'"
    :title="blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target?.name })"
    :name="target?.name"
    :code="target?.email"
    :text="blocked ? t(`${KEY}.blocked.${blockedBy}`) : t(`${KEY}.text`)"
    :facts="facts"
    :advice="blocked ? t(`${KEY}.advice.${blockedBy}`) : ''"
    :busy="busy"
    :error="error"
    :cancel-label="blocked ? t(`${KEY}.close`) : t(`${KEY}.cancel`)"
    :confirm-label="busy ? t(`${KEY}.deleting`) : t(`${KEY}.confirm`)"
    @cancel="$emit('cancel')"
    @confirm="$emit('confirm')"
  >
    <template #emblem>
      <UserAvatar
        :active="target.isActive"
        :avatar="target.avatar"
        :color="target.roleColor"
        :initials="target.initials"
        size="sm"
      />
    </template>
  </AppAskDialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'

const KEY = 'pages.usersManagement.deleteDialog'

const props = defineProps({
  /** The decorated account to delete; open while it is set. */
  target: { type: Object, default: null },
  /** Timetable sessions the server reported, when it refused. */
  sessions: { type: Number, default: 0 },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

defineEmits(['confirm', 'cancel'])

const { t } = useI18n()

/** The founding account, your own, and one that still teaches are never deleted here. */
const blockedBy = computed(() => {
  if (!props.target) return ''
  if (props.target.isProtected) return 'protected'
  if (props.target.isSelf) return 'self'
  return props.target.teaching > 0 ? 'teaching' : ''
})
const blocked = computed(() => Boolean(blockedBy.value))

const facts = computed(() => {
  if (blockedBy.value !== 'teaching') return []
  const fact = (key, icon, value) => ({ icon, label: t(`${KEY}.${key}`), value })
  return [
    fact('sections', 'bi bi-easel', props.target.teaching),
    ...(props.sessions ? [fact('lectures', 'bi bi-calendar2-week', props.sessions)] : []),
  ]
})
</script>
