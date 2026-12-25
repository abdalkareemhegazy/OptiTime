<template>
  <li class="sec" :class="{ 'is-locked': facts.locked }" :style="{ '--i': index }">
    <div class="sec__head">
      <AppSegments
        :label="t(`${KEY}.type`)"
        :model-value="section.section_type"
        :options="kinds"
        @update:model-value="editor.setSectionField(section.key, 'section_type', $event)"
      />
      <span
        v-if="facts.locked"
        class="ot-badge is-seal is-plain sec__lock"
        :title="t(`${KEY}.locked`)"
      >
        <i class="bi bi-lock-fill" aria-hidden="true"></i>{{ t(`${KEY}.lockedShort`) }}
      </span>
      <AppButton
        class="sec__remove"
        :aria-label="t(facts.locked ? `${KEY}.locked` : `${KEY}.remove`)"
        :disabled="facts.locked"
        icon="bi bi-trash3"
        size="small"
        :title="t(facts.locked ? `${KEY}.locked` : `${KEY}.remove`)"
        variant="quiet"
        @click="editor.removeSection(section.key)"
      />
    </div>

    <div class="sec__fields">
      <AppTextField
        class="sec__name"
        :error="error('section_name')"
        :label="t(`${KEY}.name`)"
        :maxlength="MAX_SECTION_NAME"
        :model-value="section.section_name"
        @update:model-value="editor.setSectionField(section.key, 'section_name', $event)"
      />
      <AppTextField
        :error="error('capacity')"
        :hint="facts.roomLimit ? t(`${KEY}.roomLimit`, { count: facts.roomLimit }) : ''"
        inputmode="numeric"
        :label="t(`${KEY}.capacity`)"
        ltr
        :model-value="String(section.capacity ?? '')"
        maxlength="4"
        type="number"
        @update:model-value="editor.setSectionField(section.key, 'capacity', $event)"
      />
      <AppTextField
        :error="error('meetings_per_week')"
        inputmode="numeric"
        :label="t(`${KEY}.meetings`)"
        ltr
        :model-value="String(section.meetings_per_week ?? '')"
        optional
        :placeholder="t(`${KEY}.auto`)"
        maxlength="2"
        type="number"
        @update:model-value="editor.setSectionField(section.key, 'meetings_per_week', $event)"
      />
      <AppTextField
        :error="error('meeting_minutes')"
        inputmode="numeric"
        :label="t(`${KEY}.meetingMinutes`)"
        ltr
        :model-value="String(section.meeting_minutes ?? '')"
        optional
        :placeholder="t(`${KEY}.auto`)"
        maxlength="3"
        type="number"
        @update:model-value="editor.setSectionField(section.key, 'meeting_minutes', $event)"
      />
    </div>

    <p class="sec__facts">
      <span>{{ t(`${KEY}.perWeek`, { count: facts.weeklySessions }) }}</span>
      <span v-if="facts.usage?.sessions">{{
        t(`${KEY}.placed`, { count: facts.usage.sessions })
      }}</span>
    </p>
    <p v-for="flag in flags" :key="flag" class="ot-note is-danger sec__flag">
      <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ flag }}
    </p>

    <!-- Who teaches it -->
    <div class="sec__teachers">
      <span class="ot-field__label">{{ t(`${KEY}.teachers`) }}</span>
      <ul v-if="section.instructor_ids.length" class="sec__chosen">
        <li
          v-for="id in section.instructor_ids"
          :key="id"
          class="person"
          :class="{ 'is-off': teacher(id) && !teacher(id).isActive, 'is-over': teacher(id)?.over }"
        >
          <i
            v-if="editor.teacherLocked(section, id)"
            class="bi bi-lock-fill"
            aria-hidden="true"
          ></i>
          <span class="person__name">{{ teacher(id)?.name || t(`${KEY}.unknownTeacher`) }}</span>
          <small v-if="teacher(id) && !teacher(id).isActive">{{ t(`${KEY}.teacherOff`) }}</small>
          <small v-else-if="teacher(id)?.over">{{ t(`${KEY}.teacherOver`) }}</small>
          <button
            type="button"
            class="person__remove"
            :aria-label="
              t(editor.teacherLocked(section, id) ? `${KEY}.teacherLocked` : `${KEY}.removeTeacher`)
            "
            :disabled="editor.teacherLocked(section, id)"
            :title="
              t(editor.teacherLocked(section, id) ? `${KEY}.teacherLocked` : `${KEY}.removeTeacher`)
            "
            @click="editor.toggleTeacher(section.key, id)"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </li>
      </ul>
      <p v-else class="sec__lack">{{ t(`${KEY}.noTeacher`) }}</p>
      <AppButton
        v-if="editor.teacherPicker.key !== section.key"
        class="sec__add"
        icon="bi bi-person-plus"
        size="small"
        @click="editor.openTeacherPicker(section.key)"
      >
        {{ t(`${KEY}.addTeacher`) }}
      </AppButton>
      <TeacherPicker v-else class="sec__picker" :editor="editor" :section-key="section.key" />
      <p v-if="error('instructor_ids')" class="ot-field__error" role="alert">
        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i
        >{{ error('instructor_ids') }}
      </p>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import { MAX_SECTION_NAME, SECTION_TYPES } from '@/features/courses/lib/courseRules'
import TeacherPicker from '@/features/courses/ui/components/file/TeacherPicker.vue'

/**
 * One section of the course: its kind, name and seats, how it meets in the
 * week (or left to the course's hours), what the timetable will make of it,
 * and its teachers. One whose lectures are published or marked keeps its
 * kind and its place, and says so.
 */
const KEY = 'pages.coursesManagement.editor.section'
const PAGE = 'pages.coursesManagement'

const props = defineProps({
  editor: { type: Object, required: true },
  section: { type: Object, required: true },
  index: { type: Number, required: true },
  /** Teacher id → name, activity and load. */
  teacherIndex: { type: Map, required: true },
})

const { t } = useI18n()

const facts = computed(() => props.editor.sectionFacts[props.index] ?? {})
const teacher = (id) => props.teacherIndex.get(id) ?? null
const error = (field) => props.editor.errors[`sections.${props.section.key}.${field}`] ?? ''

/** What will keep it out of the timetable, in words. */
const flags = computed(() =>
  [
    facts.value.tooBig && t(`${KEY}.tooBig`, { count: facts.value.roomLimit }),
    facts.value.noLab && t(`${KEY}.noLab`),
    facts.value.teachersOff && t(`${KEY}.teachersOff`),
  ].filter(Boolean),
)

const kinds = computed(() =>
  SECTION_TYPES.map((value) => ({
    value,
    label: t(`${PAGE}.sectionTypes.${value}`),
    disabled: facts.value.locked || !props.editor.sectionTypes.includes(value),
  })),
)
</script>

<style scoped>
.sec {
  display: grid;
  gap: var(--ot-s-3);
  padding: var(--ot-s-4);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 6) * var(--ot-stagger));
}

.sec.is-locked {
  border-color: color-mix(in srgb, var(--ot-seal) 45%, var(--ot-border));
}

.sec__head {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
}

.sec__lock i {
  margin-inline-end: var(--ot-s-1);
}

.sec__remove {
  margin-inline-start: auto;
}

.sec__fields {
  display: grid;
  grid-template-columns: minmax(0, 1.4fr) repeat(3, minmax(0, 1fr));
  align-items: start;
  gap: var(--ot-s-3);
}

.sec__facts {
  display: flex;
  flex-wrap: wrap;
  gap: 0 var(--ot-s-3);
  margin: 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.sec__facts > span + span::before {
  content: '·';
  margin-inline-end: var(--ot-s-3);
  color: var(--ot-text-faint);
}

.sec__flag {
  margin: 0;
}

/* ---- Its teachers ---- */

.sec__teachers {
  display: grid;
  justify-items: start;
  gap: var(--ot-s-2);
  padding-block-start: var(--ot-s-3);
  border-block-start: 1px dashed var(--ot-border-soft);
}

.sec__picker {
  justify-self: stretch;
}

.sec__chosen {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.person {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-3) var(--ot-s-1);
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-50);
  font-size: var(--ot-t-sm);
  color: var(--ot-brand-700);
  animation: ot-pop var(--ot-d-base) var(--ot-ease-spring) both;
}

.person small {
  font-size: var(--ot-t-2xs);
  font-weight: 700;
}

.person.is-off {
  background: var(--ot-danger-wash);
  color: var(--ot-danger);
}

.person.is-over small {
  color: var(--ot-warning);
}

.person__remove {
  display: grid;
  place-items: center;
  inline-size: calc(var(--ot-control-sm) - var(--ot-s-2));
  block-size: calc(var(--ot-control-sm) - var(--ot-s-2));
  border: 0;
  border-radius: 50%;
  background: transparent;
  font-size: var(--ot-t-2xs);
  color: inherit;
  cursor: pointer;
}

.person__remove:disabled {
  cursor: not-allowed;
  opacity: 0.4;
}

.person__remove:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sec__lack {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-danger);
}

@media (hover: hover) and (pointer: fine) {
  .person__remove:hover:not(:disabled) {
    background: color-mix(in srgb, currentColor 14%, transparent);
  }
}

@container form (max-width: 560px) {
  .sec__fields {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .sec__name {
    grid-column: 1 / -1;
  }
}
</style>
