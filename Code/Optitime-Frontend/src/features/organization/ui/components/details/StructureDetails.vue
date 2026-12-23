<template>
  <AppSidePanel
    :open="Boolean(view)"
    :icon="kept ? KIND_ICONS[kept.kind] : ''"
    :title="kept?.name ?? ''"
    :eyebrow="eyebrow"
    :close-label="t('common.actions.close')"
    @close="shown.open = ''"
  >
    <template v-if="kept" #chips>
      <span class="re__chip" dir="ltr">{{ kept.code }}</span>
      <StructureBadge :view="kept" />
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
        <component :is="PARTS[tab] ?? StructureFacts" :key="`${tab} ${keyOf(kept)}`" :view="kept" />
      </Transition>
    </div>

    <template v-if="kept && can[kept.kind].update.value" #foot>
      <AppButton icon="bi bi-pencil" variant="primary" @click="desk.editor.openRow(kept)">
        {{ t(`${KEY}.edit.${kept.kind}`) }}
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
import { childrenOf, keyOf } from '@/features/organization/lib/structureRegister'
import { KIND_ICONS } from '@/features/organization/lib/structureView'
import { useStructureDesk } from '@/features/organization/model/composables/useStructureActions'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import LeaderTab from '@/features/organization/ui/components/details/leader/LeaderTab.vue'
import StructureFacts from '@/features/organization/ui/components/details/StructureFacts.vue'
import UnderTab from '@/features/organization/ui/components/details/UnderTab.vue'
import UnitStaff from '@/features/organization/ui/components/details/UnitStaff.vue'
import StructureBadge from '@/features/organization/ui/components/register/StructureBadge.vue'
import { useKept } from '@/lib/useKept'

/**
 * A faculty, department or office beside the register, a tab each: what it
 * is and holds, what is under it, who works in an office, and who leads it,
 * where the leader is named. Those who only read find everything here.
 */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.details`
const PARTS = { about: StructureFacts, under: UnderTab, staff: UnitStaff, leader: LeaderTab }
/** The tabs of each kind beyond what it is. */
const TABS = {
  faculty: ['under', 'leader'],
  department: ['leader'],
  unit: ['under', 'staff', 'leader'],
}
const LEADER_LACKS = ['lapsed', 'vacant', 'endingSoon']

const props = defineProps({ view: { type: Object, default: null } })

const { t } = useI18n()
const { can, shown, views } = useStructure()
const desk = useStructureDesk()
const panelId = useId()

const tab = ref('about')
const kept = useKept(() => props.view)
// Another row opened from this one starts at what it is.
watch(
  () => props.view && keyOf(props.view),
  (key) => key && (tab.value = 'about'),
)

const eyebrow = computed(() =>
  kept.value
    ? [t(`${PAGE}.kinds.${kept.value.kind}`), kept.value.aboveName].filter(Boolean).join(' · ')
    : '',
)

const COUNTS = {
  under: (view) => childrenOf(views.value, view).length,
  staff: (view) => view.counts.members,
}
const tabs = computed(() => {
  const view = kept.value
  const lack = view.lacks.find((one) => LEADER_LACKS.includes(one))
  return [
    { key: 'about', label: t(`${KEY}.tabs.about`) },
    ...TABS[view.kind].map((key) => ({
      key,
      label: t(`${KEY}.tabs.${key}.${view.kind}`),
      count: COUNTS[key]?.(view),
      wrong: key === 'leader' && lack ? t(`${PAGE}.reasons.one.${lack}`) : '',
    })),
  ]
})
</script>
