<template>
  <div class="ot-page">
    <ProgramsHead @create="editor.openCreate()" />

    <div class="ot-register">
      <FolderTabs
        :chosen="shown.college"
        :tabs="colleges.list"
        :total="colleges.total"
        @pick="shown.college = $event"
      />
      <section class="ot-paper" :aria-label="t(`${KEY}.title`)">
        <RegisterBar
          v-model:q="shown.q"
          :chips="chips"
          :facets="facets"
          :placeholder="t(`${KEY}.search`)"
          :shown="counted(`${KEY}.shown`, visible.length)"
          @clear="clear"
          @pick="pick"
          @remove="shown[$event] = ''"
        />
        <ProgramsList @create="editor.openCreate($event)" />
      </section>
    </div>
  </div>

  <ProgramDetails :view="openView" />
  <ProgramFile :editor="editor" :faculties="faculties" :schemes="schemes" :start-part="startPart" />
  <ProgramDeleteDialog
    :busy="Boolean(actions.busy.value)"
    :can-close="can.update.value"
    :error="actions.deleteError.value"
    :view="actions.pending.value"
    @cancel="actions.cancelDelete"
    @close-instead="actions.closeInstead"
    @confirm="actions.confirmDelete"
  />
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import FolderTabs from '@/components/register/FolderTabs.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import {
  provideProgramDesk,
  useProgramActions,
} from '@/features/programs/model/composables/useProgramActions'
import { useProgramEditor } from '@/features/programs/model/composables/useProgramEditor'
import { useProgramRegister } from '@/features/programs/model/composables/useProgramRegister'
import ProgramDeleteDialog from '@/features/programs/ui/components/ProgramDeleteDialog.vue'
import ProgramDetails from '@/features/programs/ui/components/details/ProgramDetails.vue'
import ProgramFile from '@/features/programs/ui/components/file/ProgramFile.vue'
import ProgramsHead from '@/features/programs/ui/components/register/ProgramsHead.vue'
import ProgramsList from '@/features/programs/ui/components/register/ProgramsList.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The academic programmes: what degrees the departments award and what each
 * takes. The head answers whether every open one has what its students need
 * and every department awards something; the table holds them under their
 * colleges; one pressed opens its details beside it.
 */
const KEY = 'pages.programs'

const { t } = useI18n()
const counted = useCounted()

const register = useProgramRegister()
const { can, faculties, programs, schemes, shown, asking, visible, openView, colleges, degrees } =
  register
const { pick, clear } = register

const editor = useProgramEditor({ store: register.store, faculties, programs })
const actions = useProgramActions(register)
const startPart = ref('card')

provideProgramDesk({
  ...actions,
  /** The programme's file, at the part asked for. */
  edit(view, part = 'card') {
    startPart.value = part
    editor.openProgram(view)
  },
})

/** One degree narrows nothing. */
const facets = computed(() =>
  degrees.value.length > 1 || shown.degree
    ? [
        {
          key: 'degree',
          label: t(`${KEY}.facts.degree`),
          chosen: shown.degree,
          choices: degrees.value.map((one) => ({ ...one, label: t(`${KEY}.degree.${one.value}`) })),
        },
      ]
    : [],
)

const NARROWED = {
  q: (words) => words,
  college: (id) => colleges.value.list.find((one) => one.id === id)?.name,
  state: (key) => t(`${KEY}.states.${key}`),
  reason: (key) => t(`${KEY}.reasons.${key}`),
  degree: (key) => t(`${KEY}.degree.${key}`),
}
const chips = computed(() =>
  asking
    .filter((key) => shown[key])
    .map((key) => ({ key, text: NARROWED[key](shown[key]) }))
    .filter((chip) => chip.text),
)
</script>
