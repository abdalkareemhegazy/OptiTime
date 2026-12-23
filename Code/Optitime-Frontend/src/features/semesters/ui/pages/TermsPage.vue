<template>
  <div class="ot-page">
    <TermsHead @create="termEditor.openCreate()" @year="yearEditor.openCreate()" />

    <div class="ot-register">
      <section class="ot-paper" :aria-label="t(`${KEY}.title`)">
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
        <TermsList
          @create="termEditor.openCreate({ yearId: $event })"
          @year="yearEditor.openCreate()"
        />
      </section>
    </div>
  </div>

  <TermDetails
    :busy="actions.switching.value === openView?.id"
    :view="openView"
    @current="actions.makeCurrent"
    @delete="actions.ask('term', $event)"
    @edit="termEditor.openSemester"
  />
  <YearDetails
    :busy="actions.switching.value === openYear?.id"
    :year="openYear"
    @current="actions.makeYearCurrent"
    @delete="actions.ask('year', $event)"
    @edit="yearEditor.openYear"
  />
  <TermFile v-if="can.create.value || can.update.value" :editor="termEditor" />
  <YearFile v-if="can.createYear.value || can.updateYear.value" :editor="yearEditor" />
  <TermsAsk :actions="actions" />
</template>

<script setup>
import { computed } from 'vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import { useAcademicYearEditor } from '@/features/semesters/model/composables/useAcademicYearEditor'
import { useSemesterEditor } from '@/features/semesters/model/composables/useSemesterEditor'
import { useTermActions } from '@/features/semesters/model/composables/useTermActions'
import { useTermRegister } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import TermsAsk from '@/features/semesters/ui/components/TermsAsk.vue'
import TermDetails from '@/features/semesters/ui/components/details/TermDetails.vue'
import TermFile from '@/features/semesters/ui/components/file/TermFile.vue'
import TermsHead from '@/features/semesters/ui/components/register/TermsHead.vue'
import TermsList from '@/features/semesters/ui/components/register/TermsList.vue'
import YearDetails from '@/features/semesters/ui/components/year/YearDetails.vue'
import YearFile from '@/features/semesters/ui/components/year/YearFile.vue'

/**
 * The academic years and their terms. The head answers which term every other
 * screen works inside and how it stands, or what needs doing first; the table
 * holds the terms under their years; a term pressed opens beside it with its
 * phases, its windows and its registration turns, and a year with its holidays.
 */
const KEY = 'pages.semestersManagement'

const { t, counted } = useTermWords()

const { store, can, today, shown, asking, clear, pick, visible, openView, openYear, facets } =
  useTermRegister()
const semesters = computed(() => store.semesters)
const years = computed(() => store.years)
const termEditor = useSemesterEditor({ semesters, years, today, canUpdate: can.update })
const yearEditor = useAcademicYearEditor({ years, semesters, today, can })
const actions = useTermActions()

const NARROWED = {
  q: (words) => words,
  state: (key) => t(`${KEY}.figures.${key}`),
  phase: (key) => t(`${KEY}.phases.status.${key}`),
}
const chips = computed(() =>
  asking
    .filter((key) => shown[key] && NARROWED[key])
    .map((key) => ({ key, text: NARROWED[key](shown[key]) })),
)
</script>
