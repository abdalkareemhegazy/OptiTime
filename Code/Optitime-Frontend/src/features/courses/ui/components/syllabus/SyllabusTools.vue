<template>
  <div class="tools">
    <div class="tools__row">
      <AppButton
        :aria-expanded="ed.state.panel === 'paste' ? 'true' : 'false'"
        icon="bi bi-clipboard-plus"
        size="small"
        :variant="ed.state.panel === 'paste' ? 'primary' : 'ghost'"
        @click="ed.openPanel('paste')"
      >
        {{ t(`${KEY}.paste.open`) }}
      </AppButton>
      <AppButton
        :aria-expanded="ed.state.panel === 'copy' ? 'true' : 'false'"
        icon="bi bi-files"
        size="small"
        :variant="ed.state.panel === 'copy' ? 'primary' : 'ghost'"
        @click="ed.openPanel('copy')"
      >
        {{ t(`${KEY}.copy.open`) }}
      </AppButton>
      <span class="tools__hint">{{ t(`${KEY}.toolsHint`) }}</span>
    </div>

    <!-- A list pasted: a topic a line -->
    <section
      v-if="ed.state.panel === 'paste'"
      class="tools__panel"
      :aria-label="t(`${KEY}.paste.open`)"
    >
      <AppTextField
        :hint="t(`${KEY}.paste.label`)"
        :label="t(`${KEY}.paste.open`)"
        :model-value="ed.state.paste.text"
        :placeholder="t(`${KEY}.paste.placeholder`)"
        :rows="6"
        @update:model-value="ed.setPaste('text', $event)"
      />
      <div class="tools__line">
        <AppTextField
          class="tools__week"
          :label="t(`${KEY}.paste.startWeek`)"
          ltr
          :model-value="String(ed.state.paste.startWeek ?? '')"
          maxlength="2"
          type="number"
          @update:model-value="ed.setPaste('startWeek', $event)"
        />
        <label class="tools__check">
          <input
            :checked="ed.state.paste.oneWeek"
            type="checkbox"
            @change="ed.setPaste('oneWeek', $event.target.checked)"
          />
          {{ t(`${KEY}.paste.oneWeek`) }}
        </label>
      </div>
      <p class="ot-note tools__preview">
        <i class="bi bi-eye" aria-hidden="true"></i>
        <span v-if="ed.pastePreview.length">
          {{
            t(countKey(`${KEY}.paste.preview`, ed.pastePreview.length), {
              count: ed.pastePreview.length,
            })
          }}
          <span dir="auto">{{ sample }}</span>
        </span>
        <span v-else>{{ t(`${KEY}.paste.nothing`) }}</span>
      </p>
      <div class="tools__actions">
        <AppButton variant="quiet" @click="ed.openPanel('paste')">{{
          t(`${KEY}.cancel`)
        }}</AppButton>
        <AppButton
          :disabled="!ed.pastePreview.length"
          icon="bi bi-plus-lg"
          variant="primary"
          @click="ed.applyPaste()"
        >
          {{ t(`${KEY}.paste.add`) }}
        </AppButton>
      </div>
    </section>

    <!-- Another course's syllabus, after this one or in its place -->
    <section
      v-if="ed.state.panel === 'copy'"
      class="tools__panel"
      :aria-label="t(`${KEY}.copy.open`)"
    >
      <div class="tools__modes" role="radiogroup" :aria-label="t(`${KEY}.copy.mode`)">
        <button
          v-for="mode in MODES"
          :key="mode"
          type="button"
          role="radio"
          class="tools__mode"
          :aria-checked="ed.state.copy.mode === mode ? 'true' : 'false'"
          @click="ed.setCopy('mode', mode)"
        >
          <i
            :class="mode === 'append' ? 'bi bi-plus-square' : 'bi bi-arrow-repeat'"
            aria-hidden="true"
          ></i>
          {{ t(`${KEY}.copy.modes.${mode}`) }}
        </button>
      </div>
      <label class="ot-search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          class="ot-input"
          type="search"
          spellcheck="false"
          :aria-label="t(`${KEY}.copy.search`)"
          :placeholder="t(`${KEY}.copy.search`)"
          :value="ed.state.copy.query"
          @input="ed.setCopy('query', $event.target.value)"
        />
      </label>
      <ul class="tools__courses">
        <li v-for="course in ed.copyChoices" :key="course.id">
          <button
            type="button"
            class="tools__course"
            :disabled="!course.topics || ed.state.copy.loading"
            @click="ed.copyFrom(course.id)"
          >
            <code dir="ltr">{{ course.code }}</code>
            <span class="tools__name">{{ course.name }}</span>
            <small>
              {{
                course.topics
                  ? t(countKey(`${KEY}.topicsCount`, course.topics), { count: course.topics })
                  : t(`${KEY}.copy.noTopics`)
              }}
            </small>
          </button>
        </li>
      </ul>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { countKey } from '@/lib/countKey'

/** Many topics at once: a list pasted (a line each), or another course's syllabus copied. */
const KEY = 'pages.coursesManagement.syllabus'
const MODES = ['append', 'replace']

const props = defineProps({
  /** The reactive object useSyllabusEditor returns. */
  ed: { type: Object, required: true },
})

const { t } = useI18n()

/** The first of what would be added, as "5: Arrays". */
const sample = computed(() =>
  props.ed.pastePreview
    .slice(0, 4)
    .map((topic) => `${topic.week_no}: ${topic.title_ar}`)
    .join(' · '),
)
</script>

<style scoped>
.tools {
  display: grid;
  gap: var(--ot-s-3);
}

.tools__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
}

.tools__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.tools__panel {
  display: grid;
  gap: var(--ot-s-3);
  padding: var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
  animation: tools-open var(--ot-d-slow) var(--ot-ease-drawer) both;
}

@keyframes tools-open {
  from {
    opacity: 0;
    clip-path: inset(0 0 100% 0 round var(--ot-r-lg));
  }
  to {
    clip-path: inset(0 0 0 0 round var(--ot-r-lg));
  }
}

.tools__line {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: var(--ot-s-3) var(--ot-s-5);
}

.tools__week {
  inline-size: 140px;
}

.tools__check {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control);
  font-size: var(--ot-t-sm);
  cursor: pointer;
}

.tools__check input {
  inline-size: var(--ot-s-4);
  block-size: var(--ot-s-4);
  accent-color: var(--ot-brand-600);
}

.tools__preview {
  margin: 0;
}

.tools__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: var(--ot-s-2);
}

/* ---- Copied from another course ---- */

.tools__modes {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
}

.tools__mode {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  cursor: pointer;
}

.tools__mode[aria-checked='true'] {
  border-color: var(--ot-brand-600);
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

.tools__mode:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tools__courses {
  display: grid;
  max-block-size: 260px;
  margin: 0;
  padding: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  list-style: none;
}

.tools__courses > li + li {
  border-block-start: 1px solid var(--ot-border-soft);
}

.tools__course {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  inline-size: 100%;
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 0;
  background: transparent;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.tools__course:disabled {
  cursor: default;
  opacity: 0.5;
}

.tools__course:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.tools__course code {
  font: 600 var(--ot-t-xs) / 1.6 var(--ot-font-en);
  color: var(--ot-brand-700);
}

.tools__name {
  flex: 1;
  min-inline-size: 0;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.tools__course small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

@media (hover: hover) and (pointer: fine) {
  .tools__course:hover:not(:disabled) {
    background: var(--ot-surface-2);
  }
}

@media (prefers-reduced-motion: reduce) {
  .tools__panel {
    animation-name: ot-fade;
  }
}
</style>
