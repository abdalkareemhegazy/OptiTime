<template>
  <AppSidePanel
    :open="Boolean(view)"
    :icon="kept ? DEGREE_ICONS[kept.degree] : ''"
    :title="kept?.name ?? ''"
    :eyebrow="kept ? `${kept.departmentName} · ${kept.facultyName}` : ''"
    :close-label="t('common.actions.close')"
    @close="toggle(kept.id)"
  >
    <template v-if="kept" #chips>
      <span class="re__chip" dir="ltr">{{ kept.code }}</span>
      <span class="re__chip">{{ t(`${PAGE}.degree.${kept.degree}`) }}</span>
      <ProgramBadge :view="kept" />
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
        <ProgramFacts v-if="tab === 'about'" :key="`about-${kept.id}`" :view="kept" />
        <ProgramYears v-else-if="tab === 'years'" :key="`years-${kept.id}`" :view="kept" />
        <ProgramPlans v-else :key="`plans-${kept.id}`" :view="kept" />
      </Transition>
    </div>

    <template v-if="kept && (can.update.value || can.plans.value)" #foot>
      <div class="details__foot">
        <AppButton
          v-if="can.update.value"
          icon="bi bi-pencil"
          variant="primary"
          @click="desk.edit(kept, tab === 'years' ? 'years' : 'card')"
        >
          {{ t(`${KEY}.edit`) }}
        </AppButton>
        <AppButton
          v-if="can.plans.value"
          icon="bi bi-journals"
          tag="router-link"
          to="/admin/study-plans"
        >
          {{ t(`${KEY}.toPlans`) }}
        </AppButton>
      </div>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { DEGREE_ICONS } from '@/features/programs/lib/programRules'
import { useProgramDesk } from '@/features/programs/model/composables/useProgramActions'
import { usePrograms } from '@/features/programs/model/composables/useProgramRegister'
import ProgramFacts from '@/features/programs/ui/components/details/ProgramFacts.vue'
import ProgramPlans from '@/features/programs/ui/components/details/ProgramPlans.vue'
import ProgramYears from '@/features/programs/ui/components/details/ProgramYears.vue'
import ProgramBadge from '@/features/programs/ui/components/register/ProgramBadge.vue'
import { useKept } from '@/lib/useKept'

/**
 * A programme beside the register, a tab each: what it is and takes, its
 * years with the students in each, and its study plans. Those who only read
 * find everything here.
 */
const PAGE = 'pages.programs'
const KEY = `${PAGE}.details`

const props = defineProps({ view: { type: Object, default: null } })

const { t } = useI18n()
const { can, toggle } = usePrograms()
const desk = useProgramDesk()
const panelId = useId()

const tab = ref('about')
const kept = useKept(
  () => props.view,
  () => (tab.value = 'about'),
)

const tabs = computed(() => [
  { key: 'about', label: t(`${KEY}.tabs.about`) },
  { key: 'years', label: t(`${KEY}.tabs.years`) },
  {
    key: 'plans',
    label: t(`${KEY}.tabs.plans`),
    count: kept.value.plans.length,
    wrong: kept.value.lacks.includes('noPlan') ? t(`${PAGE}.noPlan`) : '',
  },
])
</script>

<style scoped>
.details__foot {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

@media (max-width: 640px) {
  .details__foot > * {
    flex: 1 1 0;
  }
}
</style>
