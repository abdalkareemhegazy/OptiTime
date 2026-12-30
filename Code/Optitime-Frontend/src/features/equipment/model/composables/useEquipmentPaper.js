import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { usePaper } from '@/features/system/model/composables/usePaper'
import { saveTables } from '@/lib/paperTable'

const KEY = 'pages.equipment.papers'

/** The columns a list of units has on paper; each paper takes those it needs, with its own words for the rest. */
const COLUMNS = {
  index: { width: 30, centre: true },
  tag: { width: 88, ltr: true },
  kind: { grow: 3 },
  device: { grow: 3 },
  place: { grow: 3 },
  foundIn: { grow: 3 },
  there: { width: 48, centre: true, tick: true },
  notThere: { width: 66, centre: true, tick: true },
  note: { grow: 2, blank: true },
  takenOn: { width: 122, centre: true },
  dueOn: { width: 122, centre: true },
}

/**
 * The printed papers of the equipment, each a PDF of lists of units to be
 * signed. Only one is made at a time; `busy` says which.
 */
export function useEquipmentPaper() {
  const { t, locale } = useI18n()
  const toast = useToast()
  const textsOf = usePaper()
  const busy = ref('')

  const columns = (...keys) =>
    keys.map((key) => ({ key, label: t(`${KEY}.columns.${key}`), ...COLUMNS[key] }))
  /** A list of units, numbered from one. */
  const listed = (rows) => rows.map((row, at) => ({ index: at + 1, ...row }))
  const signatures = (who) => ({
    is: 'signatures',
    labels: who.map((one) => t(`${KEY}.signatures.${one}`)),
  })

  /**
   * @param {string} key which paper, for its heading
   * @param {() => { title: string, fileName: string, parts: any[] }} make
   */
  async function save(key, make) {
    if (busy.value) return
    busy.value = key
    try {
      const { fileName, ...document } = make()
      const texts = textsOf(t(`${KEY}.headings.${key}`))
      await saveTables({ ...document, texts, rtl: locale.value !== 'en' }, fileName)
    } catch {
      toast.error(t('common.paper.failed'))
    } finally {
      busy.value = ''
    }
  }

  return { t, busy, columns, listed, signatures, save }
}
