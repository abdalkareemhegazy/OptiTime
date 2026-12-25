<template>
  <AppAskDialog
    :open="Boolean(target)"
    :blocked="blocked"
    :icon="blocked ? 'bi bi-journal-bookmark-fill' : 'bi bi-person-x-fill'"
    :title="blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target?.name })"
    :name="target?.name"
    :code="target?.universityNumber || target?.email"
    :text="blocked ? t(`${KEY}.blockedText`) : t(`${KEY}.text`)"
    :facts="facts"
    :note="!blocked && target?.sessions ? t(`${KEY}.seatsNote`, { count: target.sessions }) : ''"
    :advice="blocked ? t(`${KEY}.advice`) : ''"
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
        color="#d97706"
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

const KEY = 'pages.studentsManagement.deleteDialog'

const props = defineProps({
  /** The decorated student to delete; open while it is set. */
  target: { type: Object, default: null },
  /** Marks the server reported, when it refused. */
  graded: { type: Number, default: 0 },
  sessions: { type: Number, default: 0 },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

defineEmits(['confirm', 'cancel'])

const { t } = useI18n()

/** A student with marks on record keeps their account. */
const blocked = computed(
  () => Boolean(props.target) && (props.target.graded > 0 || props.graded > 0),
)

const facts = computed(() => {
  if (!blocked.value) return []
  const fact = (key, icon, value) => ({ icon, label: t(`${KEY}.${key}`), value })
  return [
    fact('graded', 'bi bi-journal-check', props.graded || props.target.graded),
    fact('seats', 'bi bi-calendar2-week', props.sessions || props.target.sessions),
    fact('completedHours', 'bi bi-clock-history', props.target.completedHours),
  ]
})
</script>
