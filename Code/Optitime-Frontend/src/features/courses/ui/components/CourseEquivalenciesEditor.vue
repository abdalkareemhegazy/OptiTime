<template>
  <div class="eq">
    <ul v-if="editor.equivalencyView.length" class="eq__list">
      <li
        v-for="(item, i) in editor.equivalencyView"
        :key="item.id"
        class="eq__row"
        :class="{ 'is-archived': item.archived }"
        :style="{ '--i': i }"
      >
        <div class="eq__head">
          <code class="eq__code" dir="ltr">{{ item.code || '—' }}</code>
          <span class="eq__name" :title="item.name">{{ item.name }}</span>
          <span v-if="item.archived" class="eq__tag">{{ t(`${Q}.tags.archived`) }}</span>
          <span
            v-if="
              editor.draft.department_id &&
              item.departmentId &&
              item.departmentId !== editor.draft.department_id
            "
            class="eq__tag eq__tag--dept"
            >{{ t(`${Q}.tags.otherDepartment`) }}</span
          >
          <button
            v-if="!editor.readOnly"
            type="button"
            class="eq__remove"
            :aria-label="t(`${Q}.remove`, { code: item.code })"
            :title="t(`${Q}.remove`, { code: item.code })"
            @click="editor.removeEquivalency(i)"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </div>

        <div
          class="eq__ways"
          role="radiogroup"
          :aria-label="t(`${Q}.direction`, { code: item.code })"
        >
          <button
            v-for="direction in DIRECTIONS"
            :key="direction"
            type="button"
            role="radio"
            class="eq__way"
            :class="{ 'is-on': item.direction === direction }"
            :aria-checked="item.direction === direction ? 'true' : 'false'"
            :disabled="editor.readOnly"
            @click="editor.setEquivalencyDirection(i, direction)"
          >
            <i :class="DIRECTION_ICONS[direction]" aria-hidden="true"></i>
            <span>{{ t(`${Q}.directions.${direction}`) }}</span>
          </button>
        </div>
        <p class="eq__means" dir="auto">
          {{ t(`${Q}.means.${item.direction}`, { this: thisCode, other: item.code }) }}
        </p>

        <label v-if="!editor.readOnly" class="eq__notes">
          <i class="bi bi-sticky" aria-hidden="true"></i>
          <input
            :aria-label="t(`${Q}.notes`, { code: item.code })"
            :maxlength="editor.maxNotes"
            :placeholder="t(`${Q}.notesPlaceholder`)"
            type="text"
            :value="item.notes"
            @input="editor.setEquivalencyNotes(i, $event.target.value)"
          />
        </label>
        <p v-else-if="item.notes" class="eq__note-text">
          <i class="bi bi-sticky" aria-hidden="true"></i>{{ item.notes }}
        </p>
      </li>
    </ul>
    <p v-else class="eq__none">{{ t(`${Q}.none`) }}</p>

    <div v-if="!editor.readOnly" class="eq__foot">
      <button
        v-if="editor.equivalencyView.length < editor.maxEquivalencies"
        type="button"
        class="eq__add"
        :class="{ 'is-on': editor.equivalencyPicker.open }"
        :aria-expanded="editor.equivalencyPicker.open ? 'true' : 'false'"
        @click="editor.openEquivalencyPicker()"
      >
        <i class="bi bi-plus-lg" aria-hidden="true"></i>{{ t(`${Q}.add`) }}
      </button>
      <p v-else class="eq__limit">{{ t(`${Q}.limit`, { count: editor.maxEquivalencies }) }}</p>
    </div>
    <Transition name="eq-picker">
      <CoursePickList
        v-if="editor.equivalencyPicker.open"
        :title="t(`${Q}.picking`)"
        :query="editor.equivalencyPicker.query"
        :choices="choices"
        :search-label="t(`${R}.search`)"
        :done-label="t(`${R}.closePicker`)"
        :empty-label="t(`${R}.noMatch`)"
        @toggle="editor.toggleEquivalency($event)"
        @query="editor.setEquivalencyQuery($event)"
        @close="editor.closeEquivalencyPicker()"
      />
    </Transition>

    <p v-if="editor.errors.equivalencies" class="eq__error" role="alert">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ editor.errors.equivalencies }}
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { DIRECTIONS, DIRECTION_ICONS } from '@/features/courses/lib/equivalencies'
import CoursePickList from '@/features/courses/ui/components/CoursePickList.vue'

const props = defineProps({
  /** The course editor's state (useCourseEditor). */
  editor: { type: Object, required: true },
})

const Q = 'pages.coursesManagement.editor.equivalencies'
const R = 'pages.coursesManagement.editor.requirements'

const { t } = useI18n()

/** This course, as the sentences name it before it has a code. */
const thisCode = computed(
  () =>
    String(props.editor.draft.code || '')
      .trim()
      .toUpperCase() || t(`${Q}.thisCourse`),
)

const choices = computed(() =>
  props.editor.equivalencyChoices.map((choice) => {
    let tag = ''
    let why = ''
    if (choice.reason === 'required') {
      tag = t(`${Q}.tags.required`)
      why = t(`${Q}.why.required`)
    } else if (choice.reason === 'requiring') {
      tag = t(`${Q}.tags.requiring`)
      why = t(`${Q}.why.requiring`)
    } else if (choice.reason === 'full') {
      why = t(`${Q}.limit`, { count: props.editor.maxEquivalencies })
    } else if (choice.archived) {
      tag = t(`${Q}.tags.archived`)
    }
    return { ...choice, tag, tone: 'muted', why }
  }),
)
</script>

<style scoped>
/*
 * Equivalent courses: a card each, the way the pass counts chosen on a
 * three-way switch and said in a sentence under it, and a note.
 */
.eq {
  --tone: var(--ot-emerald);
  --tone-ink: var(--ot-emerald);

  display: grid;
  gap: var(--ot-s-3);
}

.eq__list {
  display: grid;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.eq__row {
  display: grid;
  gap: var(--ot-s-2);
  padding: var(--ot-s-3) var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 6) * var(--ot-stagger));
}

.eq__row.is-archived {
  border-style: dashed;
}

.eq__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
}

.eq__code {
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-xs);
  background: var(--ot-surface-3);
  font: 600 var(--ot-t-xs) / 1.7 var(--ot-font-en);
  color: var(--tone-ink);
}

.eq__name {
  flex: 1 1 10em;
  min-inline-size: 0;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.eq__tag {
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: 1.8;
  color: var(--ot-text-muted);
}

.eq__tag--dept {
  background: var(--ot-info-wash);
  color: var(--ot-info);
}

.eq__remove {
  display: grid;
  place-items: center;
  inline-size: var(--ot-s-6);
  block-size: var(--ot-s-6);
  border: 0;
  border-radius: var(--ot-r-xs);
  background: none;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  cursor: pointer;
}

/* ---- Which way the pass counts ---- */

.eq__ways {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-1);
}

.eq__way {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.eq__way.is-on {
  border-color: var(--tone);
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface));
  color: var(--tone-ink);
}

.eq__way:disabled {
  cursor: default;
}

.eq__way:disabled:not(.is-on) {
  display: none;
}

.eq__means {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

/* ---- A note on the pair ---- */

.eq__notes {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  padding-inline: var(--ot-s-3);
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  color: var(--ot-text-faint);
  transition: border-color var(--ot-d-fast) var(--ot-ease);
}

.eq__notes:focus-within {
  border-color: var(--ot-brand-600);
}

.eq__notes input {
  flex: 1;
  min-inline-size: 0;
  min-block-size: var(--ot-control-sm);
  border: 0;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.eq__notes input:focus {
  outline: none;
}

.eq__note-text {
  display: flex;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.eq__none,
.eq__limit {
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

.eq__foot {
  display: flex;
}

.eq__add {
  display: inline-flex;
  align-items: center;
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

.eq__add.is-on {
  border-style: solid;
  background: color-mix(in srgb, var(--tone) 9%, var(--ot-surface));
}

.eq__add:focus-visible,
.eq__way:focus-visible,
.eq__remove:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.eq__error {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-danger);
}

.eq-picker-enter-active,
.eq-picker-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.eq-picker-enter-from,
.eq-picker-leave-to {
  opacity: 0;
  transform: translateY(calc(var(--ot-s-2) * -1));
}

@media (hover: hover) and (pointer: fine) {
  .eq__remove:hover {
    background: var(--ot-danger-wash);
    color: var(--ot-danger);
  }

  .eq__way:hover:not(:disabled, .is-on) {
    border-color: var(--ot-border-strong);
    color: var(--ot-text);
  }

  .eq__add:hover {
    background: color-mix(in srgb, var(--tone) 7%, var(--ot-surface));
  }
}

@media (prefers-reduced-motion: reduce) {
  .eq__row {
    animation: none;
  }

  .eq-picker-enter-active,
  .eq-picker-leave-active {
    transition: none;
  }
}
</style>
