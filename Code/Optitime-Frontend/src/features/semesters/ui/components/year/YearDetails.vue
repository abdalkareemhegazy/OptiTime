<template>
  <AppSidePanel
    :open="Boolean(year)"
    icon="bi bi-calendar-range"
    :title="kept?.code ?? ''"
    :eyebrow="t(`${KEY}.eyebrow`)"
    :close-label="t('common.actions.close')"
    @close="showYear(kept.id)"
  >
    <template v-if="kept?.is_current" #chips>
      <span class="ot-badge is-brand">{{ t(`${M}.year.current`) }}</span>
    </template>

    <template v-if="kept" #tools>
      <AppTabs
        v-model="tab"
        flush
        :label="t(`${KEY}.tabs.label`)"
        :panel-id="panelId"
        :tabs="tabs"
      />
    </template>

    <div v-if="kept" :id="panelId" role="tabpanel">
      <Transition name="ot-swap" mode="out-in">
        <YearFacts
          v-if="tab === 'year'"
          :key="`year-${kept.id}`"
          :busy="busy"
          :year="kept"
          @current="emit('current', kept)"
          @delete="emit('delete', kept)"
        />
        <YearHolidays v-else :key="`holidays-${kept.id}`" :year="kept" />
      </Transition>
    </div>

    <template v-if="kept && can.updateYear.value && tab === 'year'" #foot>
      <AppButton icon="bi bi-pencil" variant="primary" @click="emit('edit', kept)">
        {{ t(`${KEY}.edit`) }}
      </AppButton>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { holidaysIn } from '@/features/semesters/lib/termView'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import YearFacts from '@/features/semesters/ui/components/year/YearFacts.vue'
import YearHolidays from '@/features/semesters/ui/components/year/YearHolidays.vue'
import { useKept } from '@/lib/useKept'

/** An academic year beside the register, a tab each: the year and its terms, and its holidays. */
const M = 'pages.semestersManagement'
const KEY = `${M}.yearDetails`

const props = defineProps({
  year: { type: Object, default: null },
  /** Being made the current year. */
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['edit', 'current', 'delete'])

const { t } = useI18n()
const { store, can, showYear, yearTab } = useTerms()
const panelId = useId()

const tab = ref('year')
const kept = useKept(
  () => props.year,
  () => (tab.value = yearTab.value.tab),
)
watch(yearTab, (asked) => (tab.value = asked.tab))

const tabs = computed(() => [
  { key: 'year', label: t(`${KEY}.tabs.year`), count: kept.value.semesters_count },
  {
    key: 'holidays',
    label: t(`${KEY}.tabs.holidays`),
    count: holidaysIn(kept.value, store.holidays).length,
  },
])
</script>
