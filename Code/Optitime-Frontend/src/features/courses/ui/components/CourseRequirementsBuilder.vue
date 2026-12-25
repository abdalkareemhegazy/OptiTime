<template>
  <div class="rq">
    <!-- The requirements in one sentence -->
    <p
      class="rq__summary"
      :class="{ 'is-none': !editor.requirementSummary.before && !editor.requirementSummary.with }"
    >
      <i class="bi bi-chat-square-text" aria-hidden="true"></i>
      <span v-if="!editor.requirementSummary.before && !editor.requirementSummary.with">
        {{ t(`${R}.summaryNone`) }}
      </span>
      <span v-else class="rq__summary-lines">
        <span v-if="editor.requirementSummary.before" dir="auto">
          {{ t(`${R}.summaryBefore`, { list: editor.requirementSummary.before }) }}
        </span>
        <span v-if="editor.requirementSummary.with" dir="auto">
          {{ t(`${R}.summaryWith`, { list: editor.requirementSummary.with }) }}
        </span>
      </span>
    </p>

    <div
      v-for="kind in KINDS"
      :key="kind"
      class="rq__kind"
      :class="[`rq__kind--${kind}`, { 'is-picking': editor.requirementPicker.kind === kind }]"
    >
      <header class="rq__head">
        <span class="rq__icon" aria-hidden="true"><i :class="KIND_ICONS[kind]"></i></span>
        <div class="rq__head-text">
          <h4 class="rq__title">{{ t(`${R}.${kind}`) }}</h4>
          <p class="rq__hint">{{ t(`${R}.${kind}Hint`) }}</p>
        </div>
      </header>

      <ol v-if="groupsOf(kind).length" class="rq__groups">
        <li
          v-for="(group, g) in groupsOf(kind)"
          :key="`${kind}-${g}`"
          class="rq__group"
          :style="{ '--g': g }"
        >
          <span v-if="g > 0" class="rq__and" aria-hidden="true">{{ t(`${R}.words.and`) }}</span>
          <div class="rq__card" :class="{ 'is-open': pickingFor(kind, g) }">
            <div class="rq__card-head">
              <span class="rq__num">{{ t(`${R}.requirement`, { n: g + 1 }) }}</span>
              <span v-if="group.length > 1" class="rq__any">
                <i class="bi bi-shuffle" aria-hidden="true"></i>
                {{ t(`${R}.anyOf`, { count: group.length }) }}
              </span>
              <button
                v-if="!editor.readOnly"
                type="button"
                class="rq__icon-btn rq__icon-btn--danger"
                :aria-label="t(`${R}.removeGroup`, { n: g + 1 })"
                :title="t(`${R}.removeGroup`, { n: g + 1 })"
                @click="editor.removeGroup(kind, g)"
              >
                <i class="bi bi-trash3" aria-hidden="true"></i>
              </button>
            </div>

            <ul class="rq__items">
              <li v-for="(item, i) in group" :key="item.id" class="rq__item">
                <span v-if="i > 0" class="rq__or">{{ t(`${R}.words.or`) }}</span>
                <div class="rq__course" :class="{ 'is-archived': item.archived }">
                  <code class="rq__code" dir="ltr">{{ item.code || '—' }}</code>
                  <span class="rq__name" :title="item.name">{{ item.name }}</span>
                  <span v-if="item.archived" class="rq__tag rq__tag--muted">
                    {{ t(`${R}.tags.archived`) }}
                  </span>
                  <label
                    v-if="kind === 'prerequisites'"
                    class="rq__grade"
                    :class="{ 'is-set': item.minGrade }"
                    :title="t(`${R}.minGradeHint`)"
                  >
                    <span class="rq__grade-label">{{ t(`${R}.minGrade`) }}</span>
                    <select
                      :aria-label="`${t(`${R}.minGrade`)} · ${item.code}`"
                      :disabled="editor.readOnly"
                      :value="item.minGrade || ''"
                      @change="editor.setMinGrade(g, i, $event.target.value)"
                    >
                      <option value="">{{ t(`${R}.anyPass`) }}</option>
                      <option v-for="letter in gradeOptions(item)" :key="letter" :value="letter">
                        {{ letter }}
                      </option>
                    </select>
                  </label>
                  <button
                    v-if="!editor.readOnly"
                    type="button"
                    class="rq__icon-btn"
                    :aria-label="t(`${R}.removeCourse`, { code: item.code })"
                    :title="t(`${R}.removeCourse`, { code: item.code })"
                    @click="editor.removeRequirement(kind, g, i)"
                  >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                  </button>
                </div>
              </li>
            </ul>

            <button
              v-if="!editor.readOnly && !pickingFor(kind, g)"
              type="button"
              class="rq__alt"
              aria-expanded="false"
              @click="editor.openRequirementPicker(kind, g)"
            >
              <i class="bi bi-plus-circle-dotted" aria-hidden="true"></i>
              {{ t(`${R}.addAlternative`) }}
            </button>
            <Transition name="rq-picker">
              <CourseRequirementPicker v-if="pickingFor(kind, g)" :editor="editor" :kind="kind" />
            </Transition>
          </div>
        </li>
      </ol>
      <p v-else class="rq__none">
        {{ t(kind === 'prerequisites' ? `${R}.noPrerequisites` : `${R}.noCorequisites`) }}
      </p>

      <div v-if="!editor.readOnly" class="rq__foot">
        <button
          v-if="groupsOf(kind).length < editor.maxGroups"
          type="button"
          class="rq__add"
          :class="{ 'is-on': pickingFor(kind, 'new') }"
          :aria-expanded="pickingFor(kind, 'new') ? 'true' : 'false'"
          @click="editor.openRequirementPicker(kind, 'new')"
        >
          <i class="bi bi-plus-lg" aria-hidden="true"></i>
          {{ t(`${R}.addRequirement`) }}
        </button>
        <p v-else class="rq__limit">{{ t(`${R}.limit`, { count: editor.maxGroups }) }}</p>
      </div>
      <Transition name="rq-picker">
        <CourseRequirementPicker v-if="pickingFor(kind, 'new')" :editor="editor" :kind="kind" />
      </Transition>
    </div>

    <!-- What already leans on this course -->
    <div v-if="editor.requiredBy.length" class="rq__by">
      <span class="rq__by-label">
        <i class="bi bi-arrow-return-left" aria-hidden="true"></i>{{ t(`${R}.requiredBy`) }}
      </span>
      <span
        v-for="item in editor.requiredBy"
        :key="item.id"
        class="rq__by-chip"
        :class="`rq__by-chip--${item.type}`"
        :title="
          t(item.type === 'prerequisite' ? `${R}.requiredByPre` : `${R}.requiredByCo`, {
            code: item.name || item.code,
          })
        "
        dir="ltr"
        >{{ item.code }}</span
      >
    </div>

    <p v-if="error" class="rq__error" role="alert">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ error }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { KINDS } from '@/features/courses/lib/requirements'
import CourseRequirementPicker from '@/features/courses/ui/components/CourseRequirementPicker.vue'

const props = defineProps({
  /** The course editor's state (useCourseEditor). */
  editor: { type: Object, required: true },
})

const R = 'pages.coursesManagement.editor.requirements'
const KIND_ICONS = {
  prerequisites: 'bi bi-signpost-2',
  corequisites: 'bi bi-link-45deg',
}

const { t } = useI18n()

function groupsOf(kind) {
  return props.editor.requirementView[kind] || []
}

function pickingFor(kind, group) {
  return (
    props.editor.requirementPicker.kind === kind && props.editor.requirementPicker.group === group
  )
}

/** The letters to offer; one already chosen stays even if the list failed to load. */
function gradeOptions(item) {
  const letters = props.editor.letters || []
  return item.minGrade && !letters.includes(item.minGrade) ? [item.minGrade, ...letters] : letters
}

const error = computed(() => props.editor.errors.requirements || '')
</script>

<style scoped>
/*
 * The requirements: each kind in its own sheet (what must come before, what
 * goes with it), every requirement a card of the courses any one of which will
 * do, joined by "and". The kind's colour (--tone) also tints its picker.
 */
.rq {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
}

/* ---- The requirements in one sentence ---- */

.rq__summary {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-2);
  margin: 0;
  padding: var(--ot-s-3) var(--ot-s-4);
  border-radius: var(--ot-r-md);
  background: var(--ot-brand-50);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: var(--ot-brand-700);
}

.rq__summary.is-none {
  background: var(--ot-surface-2);
  font-weight: 400;
  color: var(--ot-text-muted);
}

.rq__summary > i {
  margin-block-start: var(--ot-s-half);
}

.rq__summary-lines {
  display: grid;
  gap: var(--ot-s-1);
}

/* ---- A kind of requirement ---- */

.rq__kind {
  --tone: var(--ot-brand-600);
  --tone-ink: var(--ot-brand-700);

  display: grid;
  gap: var(--ot-s-3);
  padding: var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  transition: border-color var(--ot-d-base) var(--ot-ease);
}

.rq__kind--corequisites {
  --tone: var(--ot-violet);
  --tone-ink: var(--ot-violet);
}

.rq__kind.is-picking {
  border-color: color-mix(in srgb, var(--tone) 45%, var(--ot-border));
}

.rq__head {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-3);
}

.rq__icon {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-control-sm);
  block-size: var(--ot-control-sm);
  border-radius: var(--ot-r-sm);
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface));
  color: var(--tone);
}

.rq__head-text {
  display: grid;
  gap: var(--ot-s-half);
}

.rq__title {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
}

.rq__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.rq__none {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

/* ---- Its requirements, joined by "and" ---- */

.rq__groups {
  display: grid;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.rq__group {
  display: grid;
  gap: var(--ot-s-2);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--g), 6) * var(--ot-stagger));
}

.rq__and {
  justify-self: center;
  padding: 0 var(--ot-s-3);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.rq__card {
  display: grid;
  gap: var(--ot-s-2);
  padding: var(--ot-s-3);
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  transition: border-color var(--ot-d-base) var(--ot-ease);
}

.rq__card.is-open {
  border-color: color-mix(in srgb, var(--tone) 45%, var(--ot-border));
}

.rq__card-head {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
}

.rq__num {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--tone-ink);
}

.rq__any {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.rq__card-head .rq__icon-btn {
  margin-inline-start: auto;
}

/* ---- The courses of a requirement, joined by "or" ---- */

.rq__items {
  display: grid;
  gap: var(--ot-s-1);
  margin: 0;
  padding: 0;
  list-style: none;
}

.rq__item {
  display: grid;
  gap: var(--ot-s-1);
}

.rq__or {
  padding-inline-start: var(--ot-s-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.rq__course {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
}

.rq__course.is-archived {
  border-style: dashed;
}

.rq__code {
  flex: none;
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-xs);
  background: var(--ot-surface-3);
  font: 600 var(--ot-t-xs) / 1.7 var(--ot-font-en);
  color: var(--tone-ink);
}

.rq__name {
  flex: 1 1 10em;
  min-inline-size: 0;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.rq__tag {
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-pill);
  background: var(--ot-warning-wash);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: 1.8;
  color: var(--ot-warning);
}

.rq__tag--muted {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

/* The lowest grade it asks for: quiet until one is chosen. */
.rq__grade {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: var(--ot-s-1);
  padding-inline: var(--ot-s-2) var(--ot-s-1);
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  cursor: pointer;
}

.rq__grade.is-set {
  border-color: color-mix(in srgb, var(--ot-success) 40%, transparent);
  background: var(--ot-success-wash);
}

.rq__grade-label {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.rq__grade select {
  min-block-size: var(--ot-s-6);
  border: 0;
  background: none;
  font: 600 var(--ot-t-xs) / 1 var(--ot-font-ui);
  color: var(--ot-text);
  cursor: pointer;
}

.rq__grade.is-set select {
  color: var(--ot-success);
}

.rq__grade select:focus-visible {
  outline: none;
  border-radius: var(--ot-r-xs);
  box-shadow: var(--ot-ring);
}

.rq__icon-btn {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-s-6);
  block-size: var(--ot-s-6);
  border: 0;
  border-radius: var(--ot-r-xs);
  background: none;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

/* ---- Adding: an alternative to a requirement, or a requirement of its own ---- */

.rq__alt,
.rq__add {
  display: inline-flex;
  align-items: center;
  justify-self: start;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-3);
  border: 1px dashed color-mix(in srgb, var(--tone) 50%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--tone-ink);
  cursor: pointer;
  transition: background-color var(--ot-d-fast) var(--ot-ease);
}

.rq__add.is-on {
  border-style: solid;
  background: color-mix(in srgb, var(--tone) 9%, var(--ot-surface));
}

.rq__icon-btn:focus-visible,
.rq__alt:focus-visible,
.rq__add:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rq__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
}

.rq__limit {
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.rq-picker-enter-active,
.rq-picker-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.rq-picker-enter-from,
.rq-picker-leave-to {
  opacity: 0;
  transform: translateY(calc(var(--ot-s-2) * -1));
}

/* ---- What already requires this course ---- */

.rq__by {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
  font-size: var(--ot-t-sm);
}

.rq__by-label {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  color: var(--ot-text-muted);
}

.rq__by-chip {
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-xs);
  background: var(--ot-brand-50);
  font: 600 var(--ot-t-xs) / 1.8 var(--ot-font-en);
  color: var(--ot-brand-700);
}

.rq__by-chip--corequisite {
  background: color-mix(in srgb, var(--ot-violet) 10%, var(--ot-surface));
  color: var(--ot-violet);
}

.rq__error {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-snug);
  color: var(--ot-danger);
}

@media (hover: hover) and (pointer: fine) {
  .rq__icon-btn:hover {
    background: var(--ot-surface-3);
    color: var(--ot-text);
  }

  .rq__icon-btn--danger:hover {
    background: var(--ot-danger-wash);
    color: var(--ot-danger);
  }

  .rq__alt:hover,
  .rq__add:hover {
    background: color-mix(in srgb, var(--tone) 7%, var(--ot-surface));
  }
}

@media (prefers-reduced-motion: reduce) {
  .rq__group {
    animation: none;
  }

  .rq-picker-enter-active,
  .rq-picker-leave-active {
    transition: none;
  }
}
</style>
