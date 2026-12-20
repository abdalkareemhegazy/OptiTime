import { inject, provide, ref } from 'vue'

const SURFACE = Symbol.for('plan surface')

/** What a drawing says of the things on it, for the shared parts it is made of. */
export const usePlanSurface = () => inject(SURFACE)

/**
 * A page's drawing tells the shared parts (components/plan) what only it
 * knows: how a room's window looks from outside, under which name a wall or
 * a floor flies when a building is gone into, and what the hand is over.
 *
 * @param {{
 *   windowOf: (room: any) => { state: string, use?: number, faint?: boolean, title: string },
 *   flight: (place: any, level?: number | null) => Record<string, string>,
 *   over?: import('vue').Ref<string>,
 *   travels?: import('vue').Ref<string>,
 * }} surface `travels` is the room on its way to another place, so it is not seen at both ends
 */
export const providePlanSurface = ({ windowOf, flight, over = ref(''), travels = ref('') }) =>
  provide(SURFACE, { windowOf, flight, over, travels })
