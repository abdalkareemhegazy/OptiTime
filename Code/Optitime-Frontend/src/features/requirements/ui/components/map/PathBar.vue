<template>
  <div class="bar">
    <Transition name="ot-swap" mode="out-in">
      <div v-if="chosen" :key="chosen.id" class="bar__line">
        <p class="bar__title">
          {{ t(`${KEY}.path`) }} <b>{{ chosen.name }}</b>
        </p>
        <p v-for="side in SIDES" :key="side" class="bar__side" :class="`is-${side}`">
          {{ t(`${KEY}.${side}`) }}
          <b>{{ counted(COURSES, chosen[side].size, { zero: true }) }}</b>
        </p>
        <AppButton class="bar__back" icon="bi bi-arrows-angle-expand" size="small" @click="close()">
          {{ t(`${KEY}.back`) }}
        </AppButton>
      </div>
      <div v-else key="all" class="bar__line">
        <p class="bar__hint">
          <i class="bi bi-hand-index" aria-hidden="true"></i>{{ t(`${KEY}.hint`) }}
        </p>
        <button
          v-for="one in starts"
          :key="one.key"
          type="button"
          class="bar__start"
          @click="choose(one.course.id)"
        >
          {{ t(`${KEY}.${one.key}`) }} <b>{{ one.said }}</b>
        </button>
      </div>
    </Transition>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import { useCounted } from '@/lib/useCounted'

/**
 * Over the map: whose path is shown, how many courses are on each side of it
 * and in which colour; or how one is shown, and the two worth starting from.
 */
const KEY = 'pages.requirements.bar'
const COURSES = 'pages.requirements.courses'
const SIDES = ['before', 'after']

const { t } = useI18n()
const counted = useCounted()
const { map, chosen, choose, close } = useRequirements()

const starts = computed(() => {
  const { longest, key } = map.value
  return [
    longest.length > 1 && {
      key: 'longest',
      course: longest.at(-1),
      said: counted(COURSES, longest.length),
    },
    key && { key: 'most', course: key, said: key.name },
  ].filter(Boolean)
})
</script>

<style scoped>
.bar__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2) var(--ot-s-5);
  min-block-size: var(--ot-control);
}

.bar p {
  margin: 0;
}

.bar__title {
  font-size: var(--ot-t-md);
  line-height: var(--ot-lh-snug);
}

.bar__side,
.bar__hint {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.bar__side b {
  color: var(--ot-text);
}

/* The colour its courses and its lines have on the map. */
.bar__side::before {
  content: '';
  inline-size: var(--ot-s-3);
  block-size: var(--ot-s-3);
  border-radius: var(--ot-r-xs);
  background: var(--ot-brand-600);
}

.bar__side.is-after::before {
  background: var(--ot-seal);
}

.bar__back {
  margin-inline-start: auto;
}

.bar__hint {
  margin-inline-end: auto;
}

.bar__hint i {
  color: var(--ot-brand-500);
}

.bar__start {
  min-block-size: var(--ot-control-sm);
  padding: 0 var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease);
}

.bar__start b {
  color: var(--ot-brand-700);
}

.bar__start:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  .bar__start:hover {
    border-color: var(--ot-brand-300);
    background: var(--ot-brand-50);
  }
}
</style>
