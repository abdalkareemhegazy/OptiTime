<template>
  <AppEmpty
    v-if="!scheme.programs.length"
    icon="bi bi-mortarboard"
    :text="t(`${KEY}.programsHint`)"
    :title="t(`${KEY}.programsNone`)"
  />
  <div v-else class="programs">
    <p class="ot-paper__sub">{{ t(`${KEY}.programsHint`) }}</p>
    <ul class="ot-lines">
      <li v-for="program in scheme.programs" :key="program.id">
        <component
          :is="linked ? 'router-link' : 'div'"
          class="program"
          :to="linked ? `/admin/organization/programs?open=${program.id}` : undefined"
        >
          <span class="ot-code" dir="ltr">{{ program.code }}</span>
          <b class="program__name">{{ localName(program) }}</b>
          <small class="program__why">
            {{ t(`${KEY}.follows.${program.own ? 'own' : 'default'}`) }}
          </small>
          <i v-if="linked" class="bi bi-chevron-left ot-row__go" aria-hidden="true"></i>
        </component>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppEmpty from '@/components/common/AppEmpty.vue'
import { localName } from '@/lib/names'

/** The programmes whose students are marked on a scheme: it was chosen for them, or it is the default and none was. */
const KEY = 'pages.gradingSchemes'

defineProps({
  scheme: { type: Object, required: true },
  /** Whether the person may open a programme. */
  linked: { type: Boolean, default: false },
})
const { t } = useI18n()
</script>

<style scoped>
.programs {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

.program {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-1) var(--ot-s-3);
  min-block-size: var(--ot-control-lg);
  padding: var(--ot-s-2) var(--ot-s-4);
  color: inherit;
  text-decoration: none;
  transition: background-color var(--ot-d-fast) var(--ot-ease);
}

.program__name {
  flex: 1 1 12em;
  font-weight: 600;
}

.program__why {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

a.program:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  a.program:hover {
    background: var(--ot-surface-2);
  }
}
</style>
