<template>
  <div class="ot-page">
    <PlanHead :phone="phone" @act="act" @reason="onReason" />

    <AppEmpty
      v-if="failed"
      error
      icon="bi bi-wifi-off"
      :text="t(`${KEY}.errorText`)"
      :title="t(`${KEY}.errorTitle`)"
    >
      <AppButton icon="bi bi-arrow-clockwise" @click="reload()">{{ t(`${KEY}.retry`) }}</AppButton>
    </AppEmpty>
    <div v-else class="ot-register">
      <section
        class="ot-paper"
        :aria-busy="turning ? 'true' : 'false'"
        :aria-label="t(`${KEY}.courses`)"
      >
        <RegisterBar
          v-model:q="shown.q"
          :chips="chips"
          :placeholder="t(`${KEY}.search`)"
          :shown="map ? counted('pages.plans.courses', visible.length, { zero: true }) : ''"
          @clear="clear"
          @enter="visible[0] && !chosen && choose(visible[0].id)"
          @remove="shown[$event] = ''"
        >
          <AppSegments v-model="shown.view" :label="t(`${KEY}.views.label`)" :options="views" />
        </RegisterBar>

        <RegisterWait v-if="loading" />
        <AppEmpty
          v-else-if="map && !own.length"
          icon="bi bi-journal-plus"
          :text="t(`${KEY}.none.${mayDraw ? 'drawText' : 'text'}`)"
          :title="t(`${KEY}.none.title`)"
        >
          <AppButton v-if="mayDraw" icon="bi bi-pencil" variant="primary" @click="act('draw')">
            {{ t(`${KEY}.acts.draw`) }}
          </AppButton>
        </AppEmpty>
        <div v-else-if="map" ref="desk" class="ot-desk" :class="{ 'is-turning': turning }">
          <div class="ot-desk__main">
            <template v-if="onMap">
              <PlanTerms />
              <PathBar />
              <CourseMap :label="t(`${KEY}.mapOf`, { name: localName(plan) })" />
            </template>
            <PlanTable v-else :by="shown.view === 'terms' ? 'term' : 'group'" />
          </div>
          <CourseAside v-if="chosen && !phone" :course="chosen" />
        </div>
      </section>
    </div>
  </div>

  <CoursePanel v-if="phone" />
  <PlanFile :editor="editor" :start-part="startPart" />
  <PlanAsk :actions="actions" :plan="plan" />
  <DrawBoard
    v-if="board.answer"
    :can="{ add: canAdd }"
    :title="t('pages.plans.board.title', { name: localName(plan) })"
  />
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { OF_GROUP, OF_PLAN } from '@/features/plans/lib/planMap'
import { usePlanActions } from '@/features/plans/model/composables/usePlanActions'
import { usePlanBoard } from '@/features/plans/model/composables/usePlanBoard'
import { usePlanEditor } from '@/features/plans/model/composables/usePlanEditor'
import { usePlanPage } from '@/features/plans/model/composables/usePlanPage'
import { usePlanReport } from '@/features/plans/model/composables/usePlanReport'
import PlanFile from '@/features/plans/ui/components/file/PlanFile.vue'
import PlanAsk from '@/features/plans/ui/components/plan/PlanAsk.vue'
import PlanHead from '@/features/plans/ui/components/plan/PlanHead.vue'
import PlanTable from '@/features/plans/ui/components/plan/PlanTable.vue'
import PlanTerms from '@/features/plans/ui/components/plan/PlanTerms.vue'
import { usePlansStore } from '@/features/plans/model/stores/plans.store'
import { useDeskInSight } from '@/features/requirements/model/composables/useDeskInSight'
import DrawBoard from '@/features/requirements/ui/components/board/DrawBoard.vue'
import CourseAside from '@/features/requirements/ui/components/course/CourseAside.vue'
import CoursePanel from '@/features/requirements/ui/components/course/CoursePanel.vue'
import CourseMap from '@/features/requirements/ui/components/map/CourseMap.vue'
import PathBar from '@/features/requirements/ui/components/map/PathBar.vue'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'
import { useMedia } from '@/lib/useMedia'

/**
 * A study plan: whom it is for, whether it can be approved, and its courses
 * on the requirements map, a column a term, or in a table under their groups.
 * A course pressed opens its path, with what it needs and opens beside it. On
 * a phone, the courses under their terms or groups.
 */
const KEY = 'pages.plans.page'

const { t } = useI18n()
const counted = useCounted()
const phone = useMedia('(max-width: 720px)')
const { reason } = usePlanReport()

const page = usePlanPage()
const { plan, map, own, visible, chosen, choose, shown, asking, clear, pick } = page
const { loading, failed, turning, reload } = page
const editor = usePlanEditor({ onSaved: (answer) => (plan.value = answer) })
const actions = usePlanActions(page)
const startPart = ref('start')
const store = usePlansStore()

/** Drawn on the requirements board; saved, the board's answer is the page. */
const drawing = usePlanBoard({
  onSaved(answer) {
    plan.value = answer
    store.refresh()
  },
})
const { board } = drawing
const canAdd = computed(() => {
  const adds = board.answer?.adds_in
  return adds === null || Boolean(adds?.length)
})

const mayDraw = computed(
  () => plan.value?.status === 'draft' && plan.value.can.draw && !phone.value,
)
const onMap = computed(() => !phone.value && shown.view === 'terms')
const views = computed(() => [
  { value: 'terms', label: t(`${KEY}.views.terms`), icon: 'bi bi-layout-three-columns' },
  { value: 'groups', label: t(`${KEY}.views.groups`), icon: 'bi bi-collection' },
])

function act(key) {
  if (key === 'draw') return drawing.open(plan.value.id)
  if (key === 'clone') return editor.openCreate(plan.value.program_id, plan.value.id)
  if (key === 'details') {
    startPart.value = 'start'
    return editor.openEdit(plan.value)
  }
  return actions.ask(key)
}

/** A course's reason narrows the courses, a group's the groups; the plan's opens what puts it right. */
function onReason(code) {
  if (OF_PLAN.includes(code)) {
    if (code === 'empty') return act('draw')
    if (!plan.value.can.update) return undefined
    startPart.value = 'card'
    return editor.openEdit(plan.value)
  }
  pick('lack', code)
  if (shown.lack && OF_GROUP.includes(code)) shown.view = 'groups'
  return undefined
}

const NARROWED = {
  q: (words) => words,
  kind: (key) => t(`${KEY}.figures.${key}`),
  lack: (code) => reason(code),
}
const chips = computed(() =>
  asking.filter((key) => shown[key]).map((key) => ({ key, text: NARROWED[key](shown[key]) })),
)

const desk = ref(null)
useDeskInSight(
  desk,
  () => chosen.value,
  () => onMap.value,
)
</script>
