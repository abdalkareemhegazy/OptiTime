<template>
  <div class="ot-page">
    <TeachersHead @create="editor.openCreate()" />

    <div class="ot-register">
      <FolderTabs
        :chosen="shown.college"
        :tabs="colleges.list"
        :total="colleges.total"
        @pick="pickCollege"
      />
      <section class="ot-paper" :aria-label="t(`${KEY}.title`)">
        <FolderChips
          v-if="college && college.departments.length > 1"
          :chosen="shown.department"
          :folder="college"
          @pick="shown.department = $event"
        />
        <RegisterBar
          v-model:q="shown.q"
          :chips="chips"
          :facets="facets"
          :placeholder="t(`${KEY}.search`)"
          :shown="counted(`${KEY}.shown`, visible.length, { zero: true })"
          @clear="clear"
          @pick="pick"
          @remove="shown[$event] = ''"
        />
        <TeachersList @create="editor.openCreate($event)" />
      </section>
    </div>
  </div>

  <TeacherDetails :saves="saves" :view="openView" />
  <!-- Whoever only reads the teachers has no file to open. -->
  <TeacherFile v-if="editor.parts.length" :editor="editor" :start-part="startPart" />
  <AppAskDialog
    :busy="Boolean(actions.busy.value)"
    :cancel-label="t('common.actions.cancel')"
    :confirm-label="actions.teaching.value ? t(`${KEY}.ask.closeInstead`) : t(`${KEY}.ask.confirm`)"
    :confirm-icon="actions.teaching.value ? 'bi bi-slash-circle' : 'bi bi-trash3'"
    :error="actions.deleteError.value"
    :name="actions.pending.value?.name ?? ''"
    :note="stillTeaching"
    :open="Boolean(actions.pending.value)"
    :text="t(`${KEY}.ask.text`)"
    thing-icon="bi bi-person-video3"
    :title="t(`${KEY}.ask.title`)"
    @cancel="actions.cancelDelete()"
    @confirm="actions.teaching.value ? actions.closeInstead() : actions.confirmDelete()"
  />
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import FolderChips from '@/components/register/FolderChips.vue'
import FolderTabs from '@/components/register/FolderTabs.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import {
  provideTeacherDesk,
  useTeacherActions,
} from '@/features/instructors/model/composables/useTeacherActions'
import { useTeacherEditor } from '@/features/instructors/model/composables/useTeacherEditor'
import { useTeacherRegister } from '@/features/instructors/model/composables/useTeacherRegister'
import TeacherDetails from '@/features/instructors/ui/components/details/TeacherDetails.vue'
import TeacherFile from '@/features/instructors/ui/components/file/TeacherFile.vue'
import TeachersHead from '@/features/instructors/ui/components/register/TeachersHead.vue'
import TeachersList from '@/features/instructors/ui/components/register/TeachersList.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The teachers: who teaches, what they may teach, and the hours they carry
 * against those agreed. The head answers whether every active teacher has
 * what the timetable needs; the table holds them under their departments; one
 * pressed opens beside it, their own record with them for whoever keeps the
 * accounts.
 */
const KEY = 'pages.teachers'

const { t } = useI18n()
const counted = useCounted()

const register = useTeacherRegister()
const {
  can,
  shown,
  asking,
  clear,
  pick,
  pickCollege,
  visible,
  openView,
  colleges,
  college,
  facets,
} = register
/** How many times a file was saved: the details open read their teacher again. */
const saves = ref(0)
const editor = useTeacherEditor({
  can,
  onSaved: (id) => {
    shown.open = id
    saves.value += 1
  },
})
const actions = useTeacherActions(register)
const startPart = ref('')

provideTeacherDesk({
  ...actions,
  /** The teacher's file, at the part asked for. */
  edit(view, part) {
    startPart.value = part
    editor.openEdit(view)
  },
})

const stillTeaching = computed(() => {
  const held = actions.teaching.value
  return held
    ? t(`${KEY}.ask.stillTeaching`, {
        sections: counted(`${KEY}.sections`, held.sections),
        sessions: counted(`${KEY}.lectures`, held.sessions, { zero: true }),
      })
    : ''
})

const NARROWED = {
  q: (words) => words,
  department: (id) => college.value?.departments.find((one) => one.id === id)?.name,
  state: (key) => t(`${KEY}.figures.${key}`),
  reason: (key) => t(`${KEY}.reasons.${key}`, { term: '' }),
  specialization: (id) =>
    facets.value
      .find((one) => one.key === 'specialization')
      ?.choices.find((one) => one.value === id)?.label,
  rank: (key) =>
    facets.value.find((one) => one.key === 'rank')?.choices.find((one) => one.value === key)?.label,
}
const chips = computed(() =>
  asking
    .filter((key) => shown[key] && NARROWED[key])
    .map((key) => ({ key, text: NARROWED[key](shown[key]) }))
    .filter((chip) => chip.text),
)
</script>
