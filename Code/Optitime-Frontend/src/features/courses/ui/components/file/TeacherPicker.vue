<template>
  <div ref="root" class="picker">
    <div class="picker__head">
      <label class="ot-search picker__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          ref="input"
          class="ot-input"
          type="search"
          spellcheck="false"
          :aria-label="t(`${KEY}.teacherSearch`)"
          :placeholder="t(`${KEY}.teacherSearch`)"
          :value="editor.teacherPicker.query"
          @input="editor.setTeacherQuery($event.target.value)"
          @keydown.esc.stop.prevent="editor.openTeacherPicker(sectionKey)"
        />
      </label>
      <AppButton size="small" variant="primary" @click="editor.openTeacherPicker(sectionKey)">
        {{ t(`${KEY}.closePicker`) }}
      </AppButton>
    </div>

    <ul v-if="choices.length" class="picker__list">
      <li v-for="choice in choices" :key="choice.id">
        <button
          type="button"
          class="pick"
          role="checkbox"
          :aria-checked="choice.chosen ? 'true' : 'false'"
          :disabled="choice.locked"
          :title="choice.locked ? t(`${KEY}.teacherLocked`) : undefined"
          @click="editor.toggleTeacher(sectionKey, choice.id)"
        >
          <span class="pick__box" aria-hidden="true"><i class="bi bi-check2"></i></span>
          <span class="pick__text">
            <span class="pick__name">{{ choice.name }}</span>
            <small>
              {{ t(`${KEY}.teacherHours`, { planned: choice.plannedHours, max: choice.maxHours }) }}
            </small>
          </span>
          <span v-if="!choice.isActive" class="ot-badge is-plain">{{
            t(`${KEY}.teacherOff`)
          }}</span>
          <span v-else-if="choice.over" class="ot-badge is-warning">{{
            t(`${KEY}.teacherOver`)
          }}</span>
          <span v-else-if="choice.sameDepartment" class="ot-badge is-brand">
            {{ t(`${KEY}.sameDepartment`) }}
          </span>
        </button>
      </li>
    </ul>
    <p v-else class="picker__empty">{{ t(`${KEY}.noTeachers`) }}</p>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { intoSight } from '@/lib/motion/intoSight'
import { hasMouse } from '@/lib/useMedia'

/**
 * The teachers a section can be given, to tick: the course's own department
 * first, each with the hours they already teach a week and their limit. One
 * whose lectures here are published or marked stays, and says so.
 */
const KEY = 'pages.coursesManagement.editor.section'
/** A long list is drawn as far as anyone scrolls; the search finds the rest. */
const MOST = 60

const props = defineProps({
  editor: { type: Object, required: true },
  sectionKey: { type: String, required: true },
})

const { t } = useI18n()
const root = ref(null)
const input = ref(null)

const choices = computed(() => props.editor.teacherChoices.slice(0, MOST))

onMounted(() => {
  intoSight(root.value)
  // With a mouse the search is ready; a phone keeps its keyboard down.
  if (hasMouse()) input.value?.focus({ preventScroll: true })
})
</script>

<style scoped>
.picker {
  display: grid;
  gap: var(--ot-s-2);
  padding: var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  scroll-margin: var(--ot-s-4);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
}

.picker__head {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
}

.picker__search {
  flex: 1;
  min-inline-size: 0;
}

.picker__list {
  display: grid;
  max-block-size: 280px;
  margin: 0;
  padding: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  list-style: none;
}

.picker__list > li + li {
  border-block-start: 1px solid var(--ot-border-soft);
}

.pick {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  inline-size: 100%;
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 0;
  background: transparent;
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition: background-color var(--ot-d-fast) var(--ot-ease);
}

.pick:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.pick:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.pick__box {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-s-5);
  block-size: var(--ot-s-5);
  border: 1.5px solid var(--ot-border-control);
  border-radius: var(--ot-r-xs);
  font-size: var(--ot-t-sm);
  color: transparent;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

[aria-checked='true'] > .pick__box {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-600);
  color: var(--ot-on-brand);
}

.pick__text {
  display: grid;
  flex: 1;
  min-inline-size: 0;
}

.pick__name {
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pick__text small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.picker__empty {
  margin: 0;
  padding: var(--ot-s-3);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

@media (hover: hover) and (pointer: fine) {
  .pick:hover:not(:disabled) {
    background: var(--ot-surface-2);
  }
}
</style>
