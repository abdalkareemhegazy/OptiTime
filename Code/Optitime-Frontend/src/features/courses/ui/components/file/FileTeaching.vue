<template>
  <div class="ot-form">
    <!-- What a student earns, and how long each kind of section is taught -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">{{ t(`${KEY}.sections.load`) }}</h3>
        <p class="ot-form__hint">{{ t(`${KEY}.fields.creditHint`) }}</p>
      </header>
      <div class="ot-form__grid is-three">
        <AppTextField
          :error="editor.errors.credit_hours"
          icon="bi bi-award"
          inputmode="numeric"
          :label="t(`${KEY}.fields.creditHours`)"
          ltr
          :model-value="String(editor.draft.credit_hours ?? '')"
          maxlength="2"
          type="number"
          @update:model-value="editor.setField('credit_hours', $event)"
        />
        <AppTextField
          v-for="field in hourFields"
          :key="field.name"
          :error="editor.errors[field.name]"
          :icon="field.icon"
          inputmode="numeric"
          :label="t(`${KEY}.fields.${field.label}`)"
          ltr
          :model-value="String(editor.draft[field.name] ?? '')"
          :optional="field.optional"
          :placeholder="field.optional ? t(`${KEY}.fields.sameAsRequired`) : ''"
          maxlength="2"
          type="number"
          @update:model-value="editor.setField(field.name, $event)"
        />
      </div>
      <p class="ot-field__help">{{ t(`${KEY}.fields.hoursHint`) }}</p>
    </section>

    <!-- Its sections, and who teaches each -->
    <section class="ot-form__group">
      <header class="ot-form__head">
        <h3 class="ot-form__title">
          {{ t(`${KEY}.sections.teaching`) }}
          <span class="ot-paper__count">{{ editor.draft.sections.length }}</span>
        </h3>
        <RouterLink
          v-if="editor.mode === 'edit' && canSeeSections && term"
          class="ot-link"
          :to="{
            path: '/coordinator/sections',
            query: { course: editor.draft.code, semester: term.id },
          }"
        >
          {{ t(`${KEY}.sections.openSections`) }}
        </RouterLink>
        <p class="ot-form__hint">{{ t(`${KEY}.sections.teachingHint`) }}</p>
      </header>

      <ol v-if="editor.draft.sections.length" class="secs">
        <FileSection
          v-for="(section, index) in editor.draft.sections"
          :key="section.key"
          :editor="editor"
          :index="index"
          :section="section"
          :teacher-index="teacherIndex"
        />
      </ol>
      <p v-else class="ot-note is-danger">{{ t(`${KEY}.noSectionsYet`) }}</p>

      <div class="secs__add">
        <AppButton
          v-for="type in editor.sectionTypes"
          :key="type"
          :disabled="atLimit"
          :icon="ADD_ICONS[type]"
          @click="editor.addSection(type)"
        >
          {{ t(`${KEY}.${type === 'lab' ? 'addLab' : 'addRoom'}`) }}
        </AppButton>
        <span v-if="atLimit" class="ot-field__help">
          {{ t(`${KEY}.sectionsLimit`, { count: editor.maxSections }) }}
        </span>
      </div>

      <ul v-if="editor.notices.length" class="ot-form__notes">
        <li
          v-for="notice in editor.notices"
          :key="notice.key"
          class="ot-note"
          :class="NOTE_LOOKS[notice.tone]"
        >
          <i :class="NOTE_ICONS[notice.tone]" aria-hidden="true"></i>
          {{ t(`${KEY}.notices.${notice.key}`, { count: notice.count ?? 0 }) }}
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
import FileSection from '@/features/courses/ui/components/file/FileSection.vue'
import { useAuthStore } from '@/store/auth.store'

/**
 * The course's hours and sections: what a student earns, how long each kind
 * of section is taught a week, the sections of this term with their teachers,
 * and what the timetable will make of them as they are typed.
 */
const KEY = 'pages.coursesManagement.editor'
const HOUR_FIELDS = [
  { name: 'required_hours', label: 'requiredHours', icon: 'bi bi-clock', optional: false },
  { name: 'room_consumed_hours', label: 'roomHours', icon: 'bi bi-easel2', optional: true },
  { name: 'lab_consumed_hours', label: 'labHours', icon: 'bi bi-pc-display', optional: true },
]
const ADD_ICONS = { room: 'bi bi-easel2', lab: 'bi bi-pc-display' }
const NOTE_LOOKS = { hard: 'is-danger', warn: 'is-warning', info: '' }
const NOTE_ICONS = {
  hard: 'bi bi-exclamation-octagon',
  warn: 'bi bi-exclamation-triangle',
  info: 'bi bi-info-circle',
}

const props = defineProps({
  editor: { type: Object, required: true },
  teacherIndex: { type: Map, required: true },
  /** The running term, whose sections these are. */
  term: { type: Object, default: null },
})

const { t } = useI18n()
const auth = useAuthStore()
const canSeeSections = computed(() => auth.hasPermission('sections.view'))

/** The weekly hours the category has: a theoretical course has no lab hours, and so on. */
const hourFields = computed(() =>
  HOUR_FIELDS.filter((field) => {
    if (field.name === 'room_consumed_hours') return props.editor.draft.category !== 'practical'
    if (field.name === 'lab_consumed_hours') return props.editor.draft.category !== 'theoretical'
    return true
  }),
)

const atLimit = computed(() => props.editor.draft.sections.length >= props.editor.maxSections)
</script>

<style scoped>
.secs {
  display: grid;
  gap: var(--ot-s-3);
  margin: 0;
  padding: 0;
  list-style: none;
}

.secs__add {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2);
}
</style>
