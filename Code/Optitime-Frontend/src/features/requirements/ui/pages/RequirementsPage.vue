<template>
  <div class="ot-page">
    <RequirementsHead :may-draw="mayDraw" :phone="phone" @draw="board.open(data)" />

    <div class="ot-register">
      <FolderTabs :chosen="college?.id" :tabs="colleges" @pick="pickCollege" />
      <section
        class="ot-paper"
        :aria-busy="turning ? 'true' : 'false'"
        :aria-label="t(`${KEY}.title`)"
      >
        <FolderChips :chosen="departmentId" :folder="college" one @pick="pickDepartment" />
        <RegisterBar
          v-model:q="shown.q"
          :chips="chips"
          :placeholder="t(`${KEY}.search`)"
          :shown="map ? counted(`${KEY}.courses`, visible.length, { zero: true }) : ''"
          @clear="clear"
          @enter="visible[0] && !chosen && choose(visible[0].id)"
          @remove="shown[$event] = ''"
        >
          <AppSelectField
            v-if="programs.length"
            v-model="shown.program"
            :aria-label="t(`${KEY}.program`)"
            class="program"
            icon="bi bi-mortarboard"
          >
            <option value="">{{ t(`${KEY}.wholeDepartment`) }}</option>
            <option v-for="one in programs" :key="one.id" :value="one.id">
              {{ t(`${KEY}.planOf`, { name: one.name }) }}
            </option>
          </AppSelectField>
          <AppButton
            v-if="plan && mayReadPlans"
            icon="bi bi-journals"
            tag="router-link"
            :to="{ name: 'study-plan', params: { id: plan.id } }"
            variant="ghost"
          >
            {{ t(`${KEY}.openPlan`) }}
          </AppButton>
          <AppSegments
            v-if="!phone"
            v-model="shown.view"
            :label="t(`${KEY}.views.label`)"
            :options="views"
          />
        </RegisterBar>

        <RegisterWait v-if="loading" />
        <AppEmpty
          v-else-if="failed || !own.length"
          :error="failed"
          :icon="failed ? 'bi bi-wifi-off' : 'bi bi-journal-bookmark'"
          :text="t(`${KEY}.empty.${failed ? 'errorText' : canDraw ? 'drawText' : 'noneText'}`)"
          :title="t(`${KEY}.empty.${failed ? 'errorTitle' : 'noneTitle'}`)"
        >
          <AppButton v-if="failed" icon="bi bi-arrow-clockwise" @click="reload()">
            {{ t(`${KEY}.empty.retry`) }}
          </AppButton>
          <AppButton
            v-else-if="canDraw"
            icon="bi bi-pencil"
            variant="primary"
            @click="board.open(data)"
          >
            {{ t(`${KEY}.board.openEmpty`) }}
          </AppButton>
        </AppEmpty>

        <div v-else ref="desk" class="ot-desk" :class="{ 'is-turning': turning }">
          <div class="ot-desk__main">
            <template v-if="onMap">
              <PathBar />
              <CourseMap :label="t(`${KEY}.mapOf`, { name: department?.name ?? '' })" />
            </template>
            <RequirementsList v-else :phone="phone" />
          </div>
          <CourseAside v-if="chosen && !phone" :course="chosen" />
        </div>
      </section>
    </div>
  </div>

  <CoursePanel v-if="phone" />
  <DrawBoard
    v-if="data"
    :can="data.can"
    :title="t(`${KEY}.board.title`, { name: department?.name ?? '' })"
  />
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppEmpty from '@/components/common/AppEmpty.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppSelectField from '@/components/common/AppSelectField.vue'
import FolderChips from '@/components/register/FolderChips.vue'
import FolderTabs from '@/components/register/FolderTabs.vue'
import RegisterBar from '@/components/register/RegisterBar.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { useDeskInSight } from '@/features/requirements/model/composables/useDeskInSight'
import { useDrawingBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { useRequirementsMap } from '@/features/requirements/model/composables/useRequirementsMap'
import RequirementsHead from '@/features/requirements/ui/components/RequirementsHead.vue'
import DrawBoard from '@/features/requirements/ui/components/board/DrawBoard.vue'
import CourseAside from '@/features/requirements/ui/components/course/CourseAside.vue'
import CoursePanel from '@/features/requirements/ui/components/course/CoursePanel.vue'
import CourseMap from '@/features/requirements/ui/components/map/CourseMap.vue'
import PathBar from '@/features/requirements/ui/components/map/PathBar.vue'
import RequirementsList from '@/features/requirements/ui/components/table/RequirementsList.vue'
import { useCounted } from '@/lib/useCounted'
import { useMedia } from '@/lib/useMedia'
import { useAuthStore } from '@/store/auth.store'

/**
 * The requirements between a department's courses: what each needs before it
 * and what it opens. A map of them in their years, or a table in words; a
 * course pressed in either opens its path, with what it needs and opens
 * beside it. On a phone, the list and the path down the years. Whoever may
 * change the courses draws them on a board of their own.
 */
const KEY = 'pages.requirements'

const { t } = useI18n()
const counted = useCounted()
const phone = useMedia('(max-width: 720px)')
/** A programme's plan, followed from its map to its own page. */
const mayReadPlans = useAuthStore().hasPermission('study_plans.view')

const {
  data,
  shown,
  asking,
  clear,
  loading,
  failed,
  turning,
  reload,
  colleges,
  college,
  department,
  departmentId,
  programs,
  plan,
  pickCollege,
  pickDepartment,
  map,
  own,
  visible,
  chosen,
  choose,
} = useRequirementsMap()

/** Drawn by hand, or by a finger on a tablet; a phone has no room for it. */
const board = useDrawingBoard({ onSaved: reload })
const mayDraw = computed(() => Boolean(data.value?.can.draw))
const canDraw = computed(() => mayDraw.value && !phone.value)

const onMap = computed(() => !phone.value && shown.view !== 'table')
const views = computed(() => [
  { value: 'map', label: t(`${KEY}.views.map`), icon: 'bi bi-signpost-split' },
  { value: 'table', label: t(`${KEY}.views.table`), icon: 'bi bi-table' },
])

const NARROWED = {
  q: (words) => words,
  kind: (key) => t(`${KEY}.figures.${key}`),
  lack: (key) => t(`${KEY}.lacks.${key}`),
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

<style scoped>
.program {
  flex: 0 1 260px;
}
</style>
