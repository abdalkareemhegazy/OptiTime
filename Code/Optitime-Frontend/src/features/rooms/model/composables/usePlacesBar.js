import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { SHARED, SORTS, choicesOf } from '@/features/rooms/lib/placesRegister'
import { NO_BUILDING } from '@/features/rooms/lib/roomView'
import { localName } from '@/lib/names'

const KEY = 'pages.roomsManagement'
const OF_ROOMS = ['type', 'owner', 'feature', 'use']
/** What each side is narrowed by under the bar's filters; on the drawing, only what the rooms are. */
const FACETS = { plan: OF_ROOMS, rooms: ['branch', ...OF_ROOMS], places: ['branch'] }

/**
 * The register bar's words: the sides as folders, the orders of the rooms,
 * each narrowing with its choices, and what is chosen as chips.
 */
export function usePlacesBar(register) {
  const { shown, about, asks, asking, views, places, faculties, features, orders, tabs } = register
  const { t } = useI18n()

  const folders = computed(() =>
    tabs.value.map((tab) => ({ ...tab, name: t(`${KEY}.sides.${tab.id}`), color: '' })),
  )
  const sorts = computed(() =>
    shown.side === 'rooms'
      ? SORTS.map((value) => ({ value, label: t(`${KEY}.sorts.${value}`) }))
      : [],
  )

  const nameIn = (rows) => (id) => localName(rows.find((row) => row.id === id))
  /** What each choice of a narrowing is called. */
  const LABELS = {
    branch: (id) =>
      id === NO_BUILDING
        ? t(`${KEY}.noBuilding`)
        : places.value
            .filter((place) => place.id === id)
            .map((place) =>
              place.kind === 'building' ? `${place.code} · ${place.name}` : place.name,
            )[0],
    type: (type) => t(`${KEY}.types.${type}`),
    owner: (id) => (id === SHARED ? t(`${KEY}.owner.shared`) : nameIn(faculties.value)(id)),
    feature: (id) => nameIn(features.value)(id),
    use: (use) => t(`${KEY}.uses.${use}`),
    state: (key) => t(`${KEY}.states.${about.value}.${key}`),
    reason: (key) => t(`${KEY}.reasons.${key}`),
    q: (words) => words,
  }

  // A narrowing with one choice narrows nothing.
  const facets = computed(() =>
    FACETS[shown.side]
      .map((key) => ({
        key,
        label: t(`${KEY}.facets.${key === 'branch' ? `branch.${shown.side}` : key}`),
        chosen: shown[key],
        choices: choicesOf(key, orders.value[key], views.value, asks.value).map((choice) => ({
          ...choice,
          label: LABELS[key](choice.value),
        })),
      }))
      .filter((facet) => facet.choices.length > 1 || facet.chosen),
  )

  const chips = computed(() =>
    asking
      .filter((key) => shown[key] && LABELS[key])
      .map((key) => ({ key, text: LABELS[key](shown[key]) }))
      .filter((chip) => chip.text),
  )

  return { folders, sorts, facets, chips }
}
