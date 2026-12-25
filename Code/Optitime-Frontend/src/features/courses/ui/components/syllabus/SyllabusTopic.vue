<template>
  <li class="topic" :class="{ 'is-wrong': error }" :data-topic="topic.key">
    <span class="topic__num" dir="ltr">{{ week }}.{{ index + 1 }}</span>

    <div v-if="ed.readOnly" class="topic__read">
      <p class="topic__title">{{ topic.title_ar }}</p>
      <p v-if="topic.title_en" class="topic__en" dir="ltr">{{ topic.title_en }}</p>
      <p v-if="topic.description" class="topic__desc">{{ topic.description }}</p>
    </div>

    <div v-else class="topic__fields">
      <input
        class="ot-input topic__input"
        dir="rtl"
        type="text"
        :aria-label="t(`${KEY}.titleAr`)"
        :aria-invalid="error ? 'true' : undefined"
        :maxlength="ed.maxTitle"
        :placeholder="t(`${KEY}.titleAr`)"
        :value="topic.title_ar"
        @input="ed.setField(topic.key, 'title_ar', $event.target.value)"
      />
      <input
        class="ot-input topic__input"
        dir="ltr"
        type="text"
        :aria-label="t(`${KEY}.titleEn`)"
        :maxlength="ed.maxTitle"
        :placeholder="t(`${KEY}.titleEn`)"
        :value="topic.title_en"
        @input="ed.setField(topic.key, 'title_en', $event.target.value)"
      />
      <textarea
        v-if="ed.state.expanded[topic.key] || topic.description"
        class="ot-input topic__desc-input"
        dir="auto"
        rows="2"
        :aria-label="t(`${KEY}.description`)"
        :maxlength="ed.maxDescription"
        :placeholder="t(`${KEY}.descriptionPlaceholder`)"
        :value="topic.description"
        @input="ed.setField(topic.key, 'description', $event.target.value)"
      ></textarea>
      <p v-if="error" class="ot-field__error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ error }}
      </p>
    </div>

    <div v-if="!ed.readOnly" class="topic__acts">
      <button
        type="button"
        class="topic__btn"
        :aria-pressed="ed.state.expanded[topic.key] || topic.description ? 'true' : 'false'"
        :aria-label="t(`${KEY}.details`)"
        :title="t(`${KEY}.details`)"
        @click="ed.toggleDetails(topic.key)"
      >
        <i class="bi bi-text-paragraph" aria-hidden="true"></i>
      </button>
      <button
        type="button"
        class="topic__btn"
        :disabled="index === 0"
        :aria-label="t(`${KEY}.earlier`)"
        :title="t(`${KEY}.earlier`)"
        @click="ed.moveTopic(topic.key, -1)"
      >
        <i class="bi bi-arrow-up" aria-hidden="true"></i>
      </button>
      <button
        type="button"
        class="topic__btn"
        :disabled="last"
        :aria-label="t(`${KEY}.later`)"
        :title="t(`${KEY}.later`)"
        @click="ed.moveTopic(topic.key, 1)"
      >
        <i class="bi bi-arrow-down" aria-hidden="true"></i>
      </button>
      <label class="topic__week" :title="t(`${KEY}.moveTo`)">
        <span class="ot-visually-hidden">{{ t(`${KEY}.moveTo`) }}</span>
        <i class="bi bi-calendar-week" aria-hidden="true"></i>
        <select :value="topic.week_no" @change="ed.setWeek(topic.key, $event.target.value)">
          <option v-for="n in weekChoices" :key="n" :value="n">{{ n }}</option>
        </select>
      </label>
      <button
        type="button"
        class="topic__btn is-danger"
        :aria-label="t(`${KEY}.remove`)"
        :title="t(`${KEY}.remove`)"
        @click="ed.removeTopic(topic.key)"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * One topic of a week: its title in Arabic (required) and English, what it
 * covers if that is worth saying, and the presses that move it within its
 * week, to another week, or out.
 */
const KEY = 'pages.coursesManagement.syllabus'

const props = defineProps({
  ed: { type: Object, required: true },
  topic: { type: Object, required: true },
  week: { type: Number, required: true },
  index: { type: Number, required: true },
  last: { type: Boolean, default: false },
  /** How many weeks a topic may move to. */
  weeks: { type: Number, required: true },
})

const { t } = useI18n()
const error = computed(() => props.ed.errors[props.topic.key] ?? '')
const weekChoices = computed(() => Array.from({ length: props.weeks }, (_, i) => i + 1))
</script>

<style scoped>
.topic {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: start;
  gap: var(--ot-s-3);
  padding-block: var(--ot-s-3);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
}

.topic + .topic {
  border-block-start: 1px dashed var(--ot-border-soft);
}

.topic__num {
  min-inline-size: var(--ot-s-8);
  padding-block-start: var(--ot-s-2);
  font: 600 var(--ot-t-xs) / 1.6 var(--ot-font-en);
  color: var(--ot-brand-600);
  font-variant-numeric: tabular-nums;
}

.topic.is-wrong .topic__num {
  color: var(--ot-danger);
}

/* ---- Read, or written ---- */

.topic__read {
  display: grid;
  gap: var(--ot-s-half);
}

.topic__title,
.topic__en,
.topic__desc {
  margin: 0;
}

.topic__title {
  font-weight: 600;
}

.topic__en {
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.topic__desc {
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-faint);
}

.topic__fields {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: var(--ot-s-2);
}

.topic__desc-input,
.topic__fields .ot-field__error {
  grid-column: 1 / -1;
}

.topic__desc-input {
  resize: vertical;
}

/* ---- What can be done with it ---- */

.topic__acts {
  display: flex;
  align-items: center;
  gap: var(--ot-s-half);
  padding-block-start: var(--ot-s-1);
}

.topic__btn {
  display: grid;
  place-items: center;
  inline-size: var(--ot-control-sm);
  block-size: var(--ot-control-sm);
  border: 0;
  border-radius: var(--ot-r-sm);
  background: transparent;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.topic__btn[aria-pressed='true'] {
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

.topic__btn:disabled {
  cursor: default;
  opacity: 0.3;
}

.topic__btn:focus-visible,
.topic__week:focus-within {
  outline: none;
  box-shadow: var(--ot-ring);
}

.topic__week {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-2);
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-sm);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.topic__week select {
  border: 0;
  background: transparent;
  font: 600 var(--ot-t-xs) / 1 var(--ot-font-en);
  color: var(--ot-text);
  cursor: pointer;
}

.topic__week select:focus {
  outline: none;
}

@media (hover: hover) and (pointer: fine) {
  .topic__btn:hover:not(:disabled) {
    background: var(--ot-surface-3);
    color: var(--ot-text);
  }

  .topic__btn.is-danger:hover {
    background: var(--ot-danger-wash);
    color: var(--ot-danger);
  }
}

/* A narrow panel: the titles one under the other, the presses under them. */
@container syllabus (max-width: 560px) {
  .topic {
    grid-template-columns: auto minmax(0, 1fr);
  }

  .topic__fields {
    grid-template-columns: minmax(0, 1fr);
  }

  .topic__acts {
    grid-column: 2;
  }
}

@media (prefers-reduced-motion: reduce) {
  .topic {
    animation: none;
  }
}
</style>
