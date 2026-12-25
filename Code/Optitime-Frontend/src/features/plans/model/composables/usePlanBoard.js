import { computed, watch } from 'vue'
import { plansService } from '@/features/plans/api/plans.service'
import {
  arrived,
  groupMoved,
  groupWritten,
  heldBy,
  left,
  planBegun,
  planBodyOf,
  planChangesOf,
  planRedrawnOver,
  universityOf,
  withGroup,
  withoutGroup,
} from '@/features/plans/lib/planDrawing'
import GroupCard from '@/features/plans/ui/components/board/GroupCard.vue'
import PlanAddFields from '@/features/plans/ui/components/board/PlanAddFields.vue'
import PlanCourseFields from '@/features/plans/ui/components/board/PlanCourseFields.vue'
import PlanGuide from '@/features/plans/ui/components/board/PlanGuide.vue'
import { firstTermOf, moved, written } from '@/features/requirements/lib/drawing'
import { useDrawingBoard } from '@/features/requirements/model/composables/useDrawingBoard'
import { localName } from '@/lib/names'

/** Where a course put in the plan goes while no other group is chosen. */
const FIRST = 'major_required'
const isRequired = (group) => Boolean(group?.type.endsWith('_required'))

/**
 * A study plan on the requirements board: its terms as the columns, its
 * groups beside them, every course of the university to be chosen among, and
 * the plan saved whole with whatever lines were drawn.
 *
 * @param {{ onSaved: (answer: any) => unknown }} options
 */
export function usePlanBoard({ onSaved }) {
  /** What the plan is drawn among, of the answer it began from. */
  let university = null
  let home = ''

  const sheet = {
    kind: 'term',
    begun(answer) {
      university = universityOf(answer)
      home = answer.department_id
      return planBegun(answer, university)
    },
    keptAs: (answer) => `plan.${answer.id}`,
    catalogue: (open, answer) =>
      computed(() =>
        open() && university
          ? { colleges: answer().places, courses: [...university.courses.values()] }
          : null,
      ),
    changesOf: planChangesOf,
    redrawnOver: (fresh, before, now) => planRedrawnOver(fresh, before, now, university),
    bodyOf: planBodyOf,
    path: (answer) => `/study-plans/${encodeURIComponent(answer.id)}/content`,
    renewPath: (answer) => `/study-plans/${encodeURIComponent(answer.id)}/drawing`,
    changed: 'CUR_PLAN_CHANGED',
    arrived: (drawing, id) => arrived(drawing, id, university),
    /** A new course is of the programme's department, in the group asked for. */
    fresh: (state) => ({ group: state.into, department_id: home }),
    cardOf: (chosen) =>
      chosen.startsWith('group:') ? { is: GroupCard, props: { groupKey: chosen.slice(6) } } : null,
    courseFields: PlanCourseFields,
    addFields: PlanAddFields,
    guide: PlanGuide,
    /** What a term asks of a student: its required hours, and how many electives it offers. */
    loadOf(courses, drawing, counted) {
      const groups = new Map(drawing.groups.map((group) => [group.key, group]))
      const required = courses.filter((course) => isRequired(groups.get(course.group)))
      const hours = required.reduce((sum, course) => sum + (Number(course.credit_hours) || 0), 0)
      const electives = courses.length - required.length
      return [
        hours && counted('pages.plans.hours', hours),
        electives && counted('pages.plans.terms.electives', electives),
      ]
    },
    extend({ state, drawing, first, answer, act, choose }) {
      const groups = computed(() => drawing.value?.groups ?? [])
      // A course put in the plan goes to a group there is: the major's required ones, else the first.
      watch(
        groups,
        (now) => {
          if (now.some((group) => group.key === state.into)) return
          state.into = (now.find((group) => group.type === FIRST) ?? now[0])?.key ?? ''
        },
        { immediate: true },
      )
      return {
        groups,
        groupName: (key) =>
          localName(
            [...groups.value, ...(first.value?.groups ?? [])].find((one) => one.key === key),
          ),
        held: (key) => heldBy(drawing.value, key),
        isRequired,
        /** Every course a new one's code is numbered among. */
        among: computed(() =>
          university && drawing.value
            ? [
                ...university.courses.values(),
                ...[...drawing.value.courses.values()].filter((course) => course.fresh),
              ]
            : undefined,
        ),
        setInto: (key) => (state.into = key),
        join(id) {
          const course = drawing.value.courses.get(id)
          const stage = course.stage ?? firstTermOf(course.level)
          act(arrived(moved(drawing.value, id, stage, Infinity, state.into), id, university))
        },
        leave(id) {
          act(left(drawing.value, id))
          choose('')
        },
        regroup: (id, key) => act(written(drawing.value, id, { group: key })),
        addGroup(type = 'major_elective') {
          const made = withGroup(drawing.value, type, answer.value.group_names)
          act(made.drawing)
          choose(`group:${made.key}`)
        },
        writeGroup: (key, what) => act(groupWritten(drawing.value, key, what), `group ${key}`),
        moveGroup: (key, by) => act(groupMoved(drawing.value, key, by)),
        dropGroup(key, to) {
          act(withoutGroup(drawing.value, key, to))
          choose('')
        },
      }
    },
  }

  const board = useDrawingBoard({ onSaved, sheet })

  /** Opened on what the plan is now. */
  async function open(planId) {
    board.open(await plansService.getDrawing(planId))
  }

  return { board, open }
}
