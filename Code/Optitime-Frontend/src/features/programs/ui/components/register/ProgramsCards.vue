<template>
  <section v-for="group in groups" :key="group.key">
    <h3 class="ot-cards__head" :style="{ '--tint': group.tint }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ group.title }}</span>
      <span class="ot-reg__tally">{{ counted(`${KEY}.shown`, group.size) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(view, index) in group.rows" :key="view.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openId === view.id }"
          :data-row="view.id"
          @click="emit('open', view.id)"
        >
          <span class="ot-card__top">
            <span class="ot-code" dir="ltr">{{ view.code }}</span>
            <span class="ot-card__name">{{ view.name }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ counted(`${KEY}.hours`, view.hours) }}</span>
            <span>{{ counted(`${KEY}.years`, view.years) }}</span>
            <span>{{ counted(`${KEY}.students`, view.students, { zero: true }) }}</span>
          </span>
          <span class="ot-card__badges">
            <ProgramBadge :view="view" />
            <span v-if="view.plan" class="ot-badge is-seal is-plain">
              {{ t(`${KEY}.planSince`, { year: view.plan.effective_from_year }) }}
            </span>
            <span v-for="lack in view.lacks" :key="lack" class="ot-badge is-danger is-plain">
              {{ t(`${KEY}.reasons.one.${lack}`) }}
            </span>
          </span>
        </button>
      </li>
      <li v-for="department in group.bare" :key="department.id" class="bare">
        <span class="ot-card__top">
          <span class="ot-code" dir="ltr">{{ department.code }}</span>
          <span class="ot-card__name">{{ localName(department) }}</span>
        </span>
        <span class="bare__why ot-lack">{{ t(`${KEY}.bare`) }}</span>
        <AppButton
          v-if="canCreate"
          icon="bi bi-plus-lg"
          size="small"
          @click="emit('create', department.id)"
        >
          {{ t(`${KEY}.addTo`) }}
        </AppButton>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import ProgramBadge from '@/features/programs/ui/components/register/ProgramBadge.vue'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/** The programmes on a phone: a short card each under its college, the table's values in a sentence. */
const KEY = 'pages.programs'

defineProps({
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t } = useI18n()
const counted = useCounted()
</script>

<style scoped>
.bare {
  display: grid;
  justify-items: start;
  gap: var(--ot-s-2);
  padding: var(--ot-s-3) var(--ot-s-4);
}

.bare__why {
  font-size: var(--ot-t-xs);
}
</style>
