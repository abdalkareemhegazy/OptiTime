<template>
  <div class="needs">
    <p v-if="!kinds.length" class="ot-note">{{ t(`${CARD}.noRequirements`) }}</p>
    <dl v-else class="ot-facts">
      <div v-for="(kind, k) in kinds" :key="kind.key" class="ot-facts__item" :style="{ '--i': k }">
        <dt>{{ t(`${CARD}.${kind.key}`) }}</dt>
        <dd class="needs__line">
          <template v-for="(group, at) in kind.groups" :key="at">
            <span v-if="at" class="needs__join">{{ t(`${CARD}.and`) }}</span>
            <span class="needs__group" :class="{ 'is-choice': group.length > 1 }">
              <template v-for="(item, index) in group" :key="item.id">
                <span v-if="index" class="needs__join">{{ t(`${CARD}.or`) }}</span>
                <button
                  type="button"
                  class="needs__course"
                  :class="{ 'is-archived': item.archived }"
                  :aria-label="t(`${CARD}.jump`, { course: `${item.code} ${item.name}` })"
                  @click="jump(item.id)"
                >
                  <b dir="ltr">{{ item.code }}</b>
                  <span class="needs__name">{{ item.name }}</span>
                  <small v-if="item.minGrade" dir="ltr">≥ {{ item.minGrade }}</small>
                </button>
              </template>
            </span>
          </template>
        </dd>
      </div>
    </dl>

    <p v-if="view.requiredBy || view.studyPlans" class="needs__by">
      <i class="bi bi-arrow-return-left" aria-hidden="true"></i>
      <span v-if="view.requiredBy">{{ t(`${CARD}.requiredBy`, { count: view.requiredBy }) }}</span>
      <span v-if="view.studyPlans">{{ t(`${CARD}.studyPlans`, { count: view.studyPlans }) }}</span>
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRegister } from '@/features/courses/model/composables/useCourseRegister'

/**
 * What the course requires, a kind a line: what must come before it (every
 * group needed, any course of a group will do), what goes with it, and what
 * counts as it. Each course is a press away; under them, what requires it.
 */
const CARD = 'pages.coursesManagement.register.card'

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const { jump } = useRegister()

const kinds = computed(() =>
  [
    { key: 'prerequisites', groups: props.view.requirements },
    { key: 'corequisites', groups: props.view.corequisites },
    // Each equivalent stands alone.
    { key: 'equivalents', groups: props.view.equivalents.map((item) => [item]) },
  ].filter((kind) => kind.groups.length),
)
</script>

<style scoped>
.needs {
  display: grid;
  gap: var(--ot-s-4);
}

.needs__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
}

.needs__group {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-1) var(--ot-s-2);
}

/* One course of several will do: they sit in one bracket. */
.needs__group.is-choice {
  padding: var(--ot-s-1) var(--ot-s-2);
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-md);
}

.needs__join {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.needs__course {
  display: inline-flex;
  align-items: baseline;
  gap: var(--ot-s-2);
  max-inline-size: 100%;
  padding: var(--ot-s-1) var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  font: inherit;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.needs__course b {
  font: 600 var(--ot-t-xs) / 1.6 var(--ot-font-en);
  color: var(--ot-brand-700);
}

.needs__name {
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 400;
  color: var(--ot-text);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.needs__course small {
  font-weight: 700;
  color: var(--ot-seal-ink);
}

.needs__course.is-archived {
  border-style: dashed;
}

.needs__course.is-archived .needs__name {
  color: var(--ot-text-faint);
  text-decoration: line-through;
}

.needs__course:active {
  transform: scale(0.97);
}

.needs__course:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.needs__by {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-1) var(--ot-s-3);
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.needs__by > span + span::before {
  content: '·';
  margin-inline-end: var(--ot-s-3);
  color: var(--ot-text-faint);
}

@media (hover: hover) and (pointer: fine) {
  .needs__course:hover {
    border-color: var(--ot-brand-400);
    background: var(--ot-brand-50);
  }
}
</style>
