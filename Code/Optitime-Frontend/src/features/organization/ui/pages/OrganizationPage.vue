<template>
  <div class="ot-page">
    <StructureHead @create="editor.openCreate($event)" />

    <div class="ot-register">
      <FolderTabs
        :chosen="shown.side"
        :label="t(`${KEY}.sides.label`)"
        :tabs="folders"
        @pick="turnTo"
      />
      <section class="ot-paper" :aria-label="t(`${KEY}.sides.${shown.side}`)">
        <RegisterBar
          v-model:q="shown.q"
          :chips="chips"
          :facets="facets"
          :placeholder="t(`${KEY}.search.${shown.side}`)"
          :shown="counted(`${KEY}.shown`, visible.length)"
          @clear="clear"
          @pick="pick"
          @remove="shown[$event] = ''"
        >
          <AppSegments v-model="shown.view" :label="t(`${KEY}.views.label`)" :options="looks" />
        </RegisterBar>
        <StructureList />
      </section>
    </div>
  </div>

  <StructureDetails :view="openView" />
  <StructureFile :editor="editor" />
  <StructureDeleteDialog
    :busy="Boolean(actions.busy.value)"
    :error="actions.deleteError.value"
    :view="actions.pending.value"
    @cancel="actions.cancelDelete"
    @close-instead="actions.closeInstead"
    @confirm="actions.confirmDelete"
  />
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppSegments from '@/components/common/AppSegments.vue'
import FolderTabs from '@/components/register/FolderTabs.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import {
  provideStructureDesk,
  useStructureActions,
} from '@/features/organization/model/composables/useStructureActions'
import { useStructureEditor } from '@/features/organization/model/composables/useStructureEditor'
import { useStructureRegister } from '@/features/organization/model/composables/useStructureRegister'
import StructureDeleteDialog from '@/features/organization/ui/components/StructureDeleteDialog.vue'
import StructureDetails from '@/features/organization/ui/components/details/StructureDetails.vue'
import StructureFile from '@/features/organization/ui/components/file/StructureFile.vue'
import StructureHead from '@/features/organization/ui/components/register/StructureHead.vue'
import StructureList from '@/features/organization/ui/components/register/StructureList.vue'
import { useCounted } from '@/lib/useCounted'

/**
 * The organisational structure: the faculties with their departments, and
 * the administrative offices one under another, each with who leads it. The
 * head answers whether every open one is led by someone holding the post;
 * the table holds them by branch, or the chart draws them under the
 * institution; one pressed opens its details beside it, where its leader is
 * named and an office's people are placed.
 */
const KEY = 'pages.organization'

const { t } = useI18n()
const counted = useCounted()

const register = useStructureRegister()
const { shown, visible, openView, tabs, branches, asking, clear, pick, turnTo } = register

const editor = useStructureEditor(register)
const actions = useStructureActions(register)
provideStructureDesk({ ...actions, editor })

/** How the side is shown: a list of its rows, or drawn as the tree it is. */
const looks = computed(() => [
  { value: '', label: t(`${KEY}.views.list`), icon: 'bi bi-list-ul' },
  { value: 'chart', label: t(`${KEY}.views.chart`), icon: 'bi bi-diagram-3' },
])

const folders = computed(() =>
  tabs.value.map((tab) => ({ ...tab, name: t(`${KEY}.sides.${tab.id}`), color: '' })),
)

/** One branch narrows nothing. */
const facets = computed(() =>
  branches.value.length > 1 || shown.branch
    ? [
        {
          key: 'branch',
          label: t(`${KEY}.branch.${shown.side}`),
          chosen: shown.branch,
          choices: branches.value,
        },
      ]
    : [],
)

const NARROWED = {
  q: (words) => words,
  branch: (id) => branches.value.find((one) => one.value === id)?.label,
  state: (key) => t(`${KEY}.states.${key}`),
  reason: (key) => t(`${KEY}.reasons.${key}`),
}
const chips = computed(() =>
  asking
    .filter((key) => shown[key])
    .map((key) => ({ key, text: NARROWED[key](shown[key]) }))
    .filter((chip) => chip.text),
)
</script>
