<template>
  <AppEmpty
    v-if="!groups.length"
    icon="bi bi-search"
    :text="t(`${KEY}.searchText`)"
    :title="t(`${KEY}.searchTitle`)"
  >
    <AppButton icon="bi bi-x-lg" @click="clear()">{{ t('common.register.clearAll') }}</AppButton>
  </AppEmpty>
  <component
    :is="phone ? RequirementsCards : RequirementsTable"
    v-else
    :groups="groups"
    :open-id="shown.course"
    @open="choose"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import RequirementsCards from '@/features/requirements/ui/components/table/RequirementsCards.vue'
import RequirementsTable from '@/features/requirements/ui/components/table/RequirementsTable.vue'

/** The courses under their years: a table on a desk, short cards on a phone, and what to say when none answers. */
const KEY = 'pages.requirements.empty'

defineProps({ phone: { type: Boolean, default: false } })

const { t } = useI18n()
const { visible, shown, choose, clear } = useRequirements()
const { stageOf } = useRequirementWords()

const groups = computed(() =>
  [...new Set(visible.value.map((course) => course.stage))]
    .sort((a, b) => (a ?? Infinity) - (b ?? Infinity))
    .map((year) => ({
      key: `${year}`,
      name: stageOf(year),
      courses: visible.value.filter((course) => course.stage === year),
    })),
)
</script>
