<template>
  <AppSidePanel
    :open="Boolean(view)"
    icon="bi bi-calendar3"
    :title="kept?.name ?? ''"
    :eyebrow="kept?.academicYear ?? ''"
    :close-label="t('common.actions.close')"
    @close="openTerm(kept.id)"
  >
    <template v-if="kept" #chips>
      <span class="re__chip" dir="ltr">{{ kept.code }}</span>
      <TermBadge :state="kept.state" />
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
        <TermFacts
          v-if="tab === 'about'"
          :key="`about-${kept.id}`"
          :busy="busy"
          :view="kept"
          @current="emit('current', kept)"
          @delete="emit('delete', kept)"
          @edit="emit('edit', kept, $event)"
        />
        <TermPhases v-else-if="tab === 'phases'" :key="`phases-${kept.id}`" :view="kept" />
        <TermWindows v-else-if="tab === 'windows'" :key="`windows-${kept.id}`" :view="kept" />
        <TermTurns v-else :key="`turns-${kept.id}`" :view="kept" />
      </Transition>
    </div>

    <template v-if="kept && can.update.value && !kept.closed && tab === 'about'" #foot>
      <AppButton icon="bi bi-pencil" variant="primary" @click="emit('edit', kept)">
        {{ t(`${KEY}.edit`) }}
      </AppButton>
    </template>
  </AppSidePanel>
</template>

<script setup>
import { computed, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import AppTabs from '@/components/common/AppTabs.vue'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import TermFacts from '@/features/semesters/ui/components/details/TermFacts.vue'
import TermPhases from '@/features/semesters/ui/components/details/TermPhases.vue'
import TermTurns from '@/features/semesters/ui/components/details/TermTurns.vue'
import TermWindows from '@/features/semesters/ui/components/details/TermWindows.vue'
import TermBadge from '@/features/semesters/ui/components/register/TermBadge.vue'
import { useKept } from '@/lib/useKept'

/**
 * A term beside the register, a tab each: what it is, the phases it moves
 * through, the windows its work opens in, and the turns its students register in.
 */
const KEY = 'pages.semestersManagement.details'

const props = defineProps({
  view: { type: Object, default: null },
  /** Being made the current term. */
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['edit', 'current', 'delete'])

const { t } = useI18n()
const { can, openTerm } = useTerms()
const panelId = useId()

const tab = ref('about')
const kept = useKept(
  () => props.view,
  () => (tab.value = 'about'),
)

const tabs = computed(() => [
  { key: 'about', label: t(`${KEY}.tabs.about`) },
  { key: 'phases', label: t(`${KEY}.tabs.phases`) },
  { key: 'windows', label: t(`${KEY}.tabs.windows`), count: kept.value.windows.length },
  { key: 'turns', label: t(`${KEY}.tabs.turns`) },
])
</script>
