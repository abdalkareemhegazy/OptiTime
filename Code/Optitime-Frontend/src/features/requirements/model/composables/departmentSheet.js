import { useFresh } from '@/api/useFresh'
import { begun } from '@/features/requirements/lib/drawing'
import { bodyOf, changesOf, redrawnOver } from '@/features/requirements/lib/drawingChanges'
import { elsewhereOf } from '@/features/requirements/lib/picking'

const PATH = '/admin/prerequisites/graph'

/**
 * A department's requirements map as the board draws it: its courses in
 * their years, the other departments' to be chosen among, and the map saved
 * whole. A study plan's sheet says the same of a plan.
 */
export const departmentSheet = {
  kind: 'year',
  begun,
  /** Where what is not saved is kept on the device. */
  keptAs: (answer) => answer.department_id,
  /** The other departments' courses, read while the board is open. */
  catalogue: (open, answer) =>
    useFresh(
      () => (open() ? `/admin/prerequisites/courses?department_id=${answer().department_id}` : ''),
      { map: elsewhereOf },
    ).data,
  changesOf,
  redrawnOver,
  bodyOf,
  path: () => PATH,
  renewPath: (answer) => `${PATH}?department_id=${answer.department_id}`,
  /** What the server says when somebody else changed it meanwhile. */
  changed: 'CUR_MAP_CHANGED',
}
