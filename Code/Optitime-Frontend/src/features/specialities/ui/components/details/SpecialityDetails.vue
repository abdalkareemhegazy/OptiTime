<template>
  <AppSidePanel
    :open="Boolean(view)"
    icon="bi bi-bookmark-star"
    :title="kept?.name ?? ''"
    :eyebrow="kept?.alt ?? ''"
    :close-label="t('common.actions.close')"
    @close="toggle(kept.id)"
  >
    <template v-if="kept" #chips>
      <span class="re__chip" dir="ltr">{{ kept.code }}</span>
      <SpecialityBadge :state="kept.state" />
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
        <SpecialityFacts
          v-if="tab === 'about'"
          :key="`about-${kept.id}`"
          :busy="busy"
          :view="kept"
          @active="emit('active', kept, $event)"
          @delete="emit('delete', kept)"
        />
        <SpecialityTeachers v-else :key="`teachers-${kept.id}`" :view="kept" />
      </Transition>
    </div>

    <template v-if="kept && can.update.value" #foot>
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
import { useSpecialities } from '@/features/specialities/model/composables/useSpecialityRegister'
import SpecialityFacts from '@/features/specialities/ui/components/details/SpecialityFacts.vue'
import SpecialityTeachers from '@/features/specialities/ui/components/details/SpecialityTeachers.vue'
import SpecialityBadge from '@/features/specialities/ui/components/register/SpecialityBadge.vue'
import { useKept } from '@/lib/useKept'

/** A speciality beside the register, a tab each: what it is, and who holds it and where they teach. */
const KEY = 'pages.specialities.details'

const props = defineProps({
  view: { type: Object, default: null },
  /** Being switched on or off. */
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['edit', 'active', 'delete'])

const { t } = useI18n()
const { can, toggle } = useSpecialities()
const panelId = useId()

const tab = ref('about')
const kept = useKept(
  () => props.view,
  () => (tab.value = 'about'),
)

const tabs = computed(() => [
  { key: 'about', label: t(`${KEY}.tabs.about`) },
  { key: 'teachers', label: t(`${KEY}.tabs.teachers`), count: kept.value.teachers },
])
</script>
