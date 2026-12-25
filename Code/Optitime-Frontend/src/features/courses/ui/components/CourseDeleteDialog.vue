<template>
  <AppAskDialog
    :open="Boolean(target)"
    :blocked="blocked"
    :icon="blocked ? 'bi bi-journal-check' : 'bi bi-journal-x'"
    :title="blocked ? t(`${KEY}.blockedTitle`) : t(`${KEY}.title`, { name: target?.name })"
    :name="target?.name"
    :code="target?.code"
    :text="blocked ? t(`${KEY}.blockedText`) : t(`${KEY}.text`)"
    :facts="facts"
    :note="!blocked && target?.sessions ? t(`${KEY}.draftNote`, { count: target.sessions }) : ''"
    :advice="blocked ? t(`${KEY}.advice`) : ''"
    :busy="busy"
    :error="error"
    :cancel-label="blocked ? t(`${KEY}.close`) : t(`${KEY}.cancel`)"
    :confirm-label="busy ? t(`${KEY}.deleting`) : t(`${KEY}.confirm`)"
    @cancel="$emit('cancel')"
    @confirm="$emit('confirm')"
  >
    <!-- What cannot be deleted can still be put out of use. -->
    <template v-if="blocked && canArchive && !target?.archived" #instead>
      <AppButton icon="bi bi-archive" :loading="busy" variant="primary" @click="$emit('archive')">
        {{ t(`${KEY}.archiveInstead`) }}
      </AppButton>
    </template>
  </AppAskDialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppAskDialog from '@/components/common/AppAskDialog.vue'

const KEY = 'pages.coursesManagement.deleteDialog'
const ICONS = {
  published: 'bi bi-calendar2-check',
  graded: 'bi bi-journal-check',
  requiredBy: 'bi bi-diagram-2',
  studyPlans: 'bi bi-journals',
}

const props = defineProps({
  /** The decorated course to delete; open while it is set. */
  target: { type: Object, default: null },
  /** What the server reported when it refused, which may be newer than the card. */
  refusal: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
  canArchive: { type: Boolean, default: false },
})

defineEmits(['confirm', 'cancel', 'archive'])

const { t } = useI18n()

/** What keeps it in place: published lectures, marks, other courses or study plans that depend on it. */
const facts = computed(() =>
  Object.entries(ICONS)
    .map(([key, icon]) => ({
      icon,
      label: t(`${KEY}.${key}`),
      value: props.refusal?.[key] ?? props.target?.[key] ?? 0,
    }))
    .filter((fact) => fact.value > 0),
)
const blocked = computed(() => Boolean(props.target) && facts.value.length > 0)
</script>
