import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { OF_LOANS, SORTS, choicesOf } from '@/features/equipment/lib/equipmentRegister'
import { NO_BUILDING, SHARED, STORE } from '@/features/equipment/lib/unitView'
import { localName } from '@/lib/names'

const KEY = 'pages.equipment'
const FACETS = ['category', 'owner', 'branch', 'state']

/**
 * The register bar's words: the sides as folders, the orders of the side
 * shown, each narrowing with its choices, and what is chosen as chips.
 */
export function useEquipmentBar(register) {
  const {
    shown,
    asking,
    units,
    visible,
    kinds,
    rooms,
    buildings,
    faculties,
    orders,
    tabs,
    states,
  } = register
  const { t } = useI18n()

  const folders = computed(() =>
    tabs.value.map((tab) => ({ ...tab, name: t(`${KEY}.sides.${tab.id}`), color: '' })),
  )
  /** By who has them, or the first to be returned, is asked for where something is lent. */
  const sorts = computed(() =>
    SORTS[shown.side]
      .filter((sort) => !OF_LOANS.includes(sort) || visible.value.some((unit) => unit.loan))
      .map((value) => ({ value, label: t(`${KEY}.sorts.${value}`) })),
  )

  const named = (rows) => (id) => localName(rows.value.find((row) => row.id === id))
  /** What each choice of a narrowing is called. */
  const LABELS = {
    q: (words) => words,
    category: (category) => t(`${KEY}.categories.${category}`),
    kind: (id) => kinds.value.find((kind) => kind.id === id)?.name,
    owner: (id) => (id === SHARED ? t(`${KEY}.owner.shared`) : named(faculties)(id)),
    branch: (id) =>
      ({ [STORE]: t(`${KEY}.stores`), [NO_BUILDING]: t(`${KEY}.noBuilding`) })[id] ??
      named(buildings)(id),
    room: (id) => rooms.value.find((room) => room.id === id)?.code,
    state: (state) => t(`${KEY}.states.${state}`),
    reason: (reason) => t(`${KEY}.reasons.${reason}`),
  }

  /** What left service is among the states, though the list leaves it out until it is asked for. */
  const choicesFor = (key) =>
    key === 'state'
      ? states.value
          .filter((state) => state.count || shown.state === state.key)
          .map((state) => ({ value: state.key, count: state.count }))
      : choicesOf(key, orders.value[key], units.value, shown)
  // A narrowing with one choice narrows nothing.
  const facets = computed(() =>
    FACETS.map((key) => ({
      key,
      label: t(`${KEY}.facets.${key}`),
      chosen: shown[key],
      choices: choicesFor(key).map((choice) => ({
        ...choice,
        label: LABELS[key](choice.value),
      })),
    })).filter((facet) => facet.choices.length > 1 || facet.chosen),
  )

  const chips = computed(() =>
    asking
      .filter((key) => shown[key])
      .map((key) => ({ key, text: LABELS[key](shown[key]) }))
      .filter((chip) => chip.text),
  )

  return { folders, sorts, facets, chips }
}
