<template>
  <AppAskDialog
    :open="Boolean(view)"
    :blocked="blocked"
    :icon="blocked ? 'bi bi-diagram-3' : 'bi bi-trash3'"
    :title="t(`${KEY}.${blocked ? 'blockedTitle' : 'title'}.${kind}`)"
    :name="kept?.name"
    :code="kept?.code"
    :text="t(`${KEY}.${blocked ? 'blockedText' : 'text'}.${kind}`)"
    :facts="facts"
    :note="goes"
    :advice="closable ? t(`${KEY}.closeAdvice`) : ''"
    :busy="busy"
    :error="error"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :confirm-label="t(`${KEY}.confirm`)"
    @cancel="emit('cancel')"
    @confirm="emit('confirm')"
  >
    <template v-if="closable" #instead>
      <AppButton
        icon="bi bi-slash-circle"
        :loading="busy"
        variant="primary"
        @click="emit('close-instead')"
      >
        {{ t(`${KEY}.closeInstead`) }}
      </AppButton>
    </template>
  </AppAskDialog>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import AppButton from '@/components/common/AppButton.vue'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import { listFormat, number } from '@/lib/formats'
import { useCounted } from '@/lib/useCounted'
import { useKept } from '@/lib/useKept'

/**
 * Before a faculty, department or office is deleted: one that still holds
 * courses, people or offices under it stays, and may be closed instead; what
 * would go with it is said before it goes.
 */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.deleteDialog`
/** What keeps each kind from being deleted, as the server counts it. */
const HOLDS = {
  faculty: ['courses', 'members'],
  department: ['courses', 'members'],
  unit: ['children', 'members'],
}
/** What is deleted with it. */
const TAKES = { faculty: ['departments', 'programs'], department: ['programs'], unit: [] }
const ICONS = {
  courses: 'bi bi-journal-bookmark',
  members: 'bi bi-people',
  children: 'bi bi-diagram-2',
}

const props = defineProps({
  /** The row to delete; open while it is set. */
  view: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})
const emit = defineEmits(['confirm', 'cancel', 'close-instead'])

const { t, locale } = useI18n()
const counted = useCounted()
const { can } = useStructure()
const kept = useKept(() => props.view)

const kind = computed(() => kept.value?.kind ?? 'faculty')
const counts = computed(() => kept.value?.counts ?? {})

const facts = computed(() =>
  HOLDS[kind.value]
    .filter((key) => counts.value[key])
    .map((key) => ({
      icon: ICONS[key],
      // A faculty's or a department's people are its students and staff; an office's, its staff.
      label: t(
        key === 'members' && kind.value !== 'unit' ? `${KEY}.people` : `${PAGE}.facts.${key}`,
      ),
      value: number(counts.value[key]),
    })),
)
const blocked = computed(() => facts.value.length > 0)
const goes = computed(() => {
  const going = TAKES[kind.value]
    .filter((key) => counts.value[key])
    .map((key) => counted(`${PAGE}.${key}`, counts.value[key]))
  return blocked.value || !going.length
    ? ''
    : t(`${KEY}.goes.${kind.value}`, { what: listFormat(locale.value).format(going) })
})
const closable = computed(() => blocked.value && kept.value.isOpen && can[kind.value].update.value)
</script>
