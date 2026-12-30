import { computed, nextTick, onBeforeUnmount, ref, unref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import { countKey } from '@/lib/countKey'
import { dayName } from '@/features/coordinator-schedule/lib/scheduleBoard'
import { paginateDays } from '@/features/coordinator-schedule/lib/timetableCanvas'
import {
  exportIcs,
  exportPdf,
  exportXlsx,
  fileNameOf,
} from '@/features/coordinator-schedule/lib/timetableExport'
import { dateFormat } from '@/lib/formats'
import { localName } from '@/lib/names'

const KEY = 'pages.timetableStudio'

/**
 * Taking a page's timetables out of OptiTime: the whole week it shows, the
 * part it is narrowed to, one cohort, teacher or room, or a sheet for each of
 * a kind; as a PDF, to the printer, as an Excel workbook, or as a calendar
 * file. The Studio, a faculty's or department's published week and a
 * person's own week all go through it, so their sheets look alike.
 *
 * The page shows `ExportDialog` with `open`, `busy`, `focusLabel` and
 * `lists`, sends its choice to `run`, and puts `TimetablePrint` with
 * `printSheets` in its template for the printer.
 *
 * @param {object} source
 * @param {import('vue').Ref<Array<object>>} source.sessions every lecture the page shows
 * @param {import('vue').Ref<Array<{ value: string, label: string }>>} source.days
 * @param {import('vue').Ref<Array<object>>} source.slots the grid's steps (its breaks)
 * @param {import('vue').Ref<object|null>} source.term the semester, which dates a calendar file
 * @param {import('vue').Ref<string>} source.title what the whole week is called
 * @param {import('vue').Ref<string>} source.subtitle said under every sheet's title
 * @param {import('vue').Ref<object>} [source.lists] { cohorts, teachers, rooms }: [{ value, label, section }]
 * @param {(session: object, value: string) => boolean} [source.matches] whether a lecture is in a part
 * @param {import('vue').Ref<string>} [source.focus] the part the page is narrowed to
 * @param {(sessions: Array<object>) => { teachers?: Array<object>, rooms?: Array<object> }} [source.extras]
 *   the workbook's sheets of teachers' loads and rooms' use
 * @param {(session: object) => string} [source.describe] a calendar event's description
 * @param {boolean} [source.showTeacher] whether the whole week's cards name their teacher (yes unless false)
 */
export function useTimetableExport(source) {
  const { t, locale } = useI18n()
  const toast = useToast()

  const open = ref(false)
  const busy = ref(false)
  /** The sheets being printed, a page each: [{ key, title, subtitle, sessions, showTeacher, days, lane }] */
  const printSheets = ref([])

  const lists = computed(() => unref(source.lists) ?? {})
  const focus = computed(() => `${unref(source.focus) ?? ''}`)

  function labelOf(value) {
    for (const list of Object.values(lists.value)) {
      const found = (list ?? []).find((item) => item.value === value)
      if (found) return found.label
    }
    return ''
  }

  const focusLabel = computed(() => (focus.value ? labelOf(focus.value) : ''))

  /** The sheets asked for: the whole week, the focus, one part, or each part of a kind. */
  function sheetsFor({ scope, type, value }) {
    const all = unref(source.sessions) ?? []
    const subtitle = unref(source.subtitle) || ''
    const sheet = (target) => ({
      key: target || 'all',
      title: target ? labelOf(target) : unref(source.title) || t(`${KEY}.print.wholeWeek`),
      subtitle,
      sessions: target ? all.filter((session) => source.matches?.(session, target)) : all,
      // A teacher's own sheet does not repeat their name on every card.
      showTeacher: target ? !`${target}`.startsWith('t:') : source.showTeacher !== false,
    })
    if (scope === 'focus' && focus.value) return [sheet(focus.value)]
    if (scope === 'one' && value) return [sheet(value)]
    if (scope === 'each') return (lists.value[type] ?? []).map((item) => sheet(item.value))
    return [sheet('')]
  }

  /** What a printed or drawn page says around its timetable. */
  function sheetTexts() {
    const date = dateFormat(locale.value, {
      dateStyle: 'long',
    }).format(new Date())
    return {
      lectures: t(`${KEY}.print.lectures`),
      generated: t(`${KEY}.print.generated`, { date }),
      footer: t(`${KEY}.print.footer`),
      page: (page, pages) => t(`${KEY}.print.page`, { page, pages }),
    }
  }

  /** The printed sheets, a week too long for one page split between its days. */
  function pagedSheets(sheets) {
    const days = unref(source.days) ?? []
    const texts = sheetTexts()
    return sheets.flatMap((sheet) => {
      const pages = paginateDays(days, sheet.sessions)
      return pages.map((page, index) => ({
        ...sheet,
        key: `${sheet.key}-${index}`,
        days: page.days,
        lane: page.lane,
        subtitle:
          pages.length > 1
            ? `${sheet.subtitle} · ${texts.page(index + 1, pages.length)}`
            : sheet.subtitle,
      }))
    })
  }

  /** Prints the sheets drawn for it, and lets them go once the printer has them. */
  function printDrawnSheets() {
    document.body.classList.add('ot-printing')
    const done = () => {
      window.removeEventListener('afterprint', done)
      document.body.classList.remove('ot-printing')
      printSheets.value = []
    }
    window.addEventListener('afterprint', done)
    window.print()
  }

  /**
   * Takes out what the dialog asked for.
   *
   * @param {{ format: 'pdf'|'print'|'xlsx'|'ics', scope?: 'all'|'focus'|'one'|'each', type?: string, value?: string }} request
   * @returns {Promise<boolean>} whether a file was made or the printer opened
   */
  async function run(request) {
    if (busy.value) return false
    const sheets = sheetsFor(request).filter((sheet) => sheet.sessions.length)
    if (!sheets.length) {
      toast.info(t(`${KEY}.export.empty`))
      return false
    }
    const format = request.format
    const term = unref(source.term) ?? null
    const termTitle = localName(term)
    const fileName = fileNameOf(
      'OptiTime',
      sheets.length === 1
        ? sheets[0].title
        : t(`${KEY}.explorer.tabs.${request.type || 'cohorts'}`),
      termTitle,
    )
    // A lecture in several of the sheets asked for (a teacher's and a room's) counts once.
    const sessions = [
      ...new Map(sheets.flatMap((sheet) => sheet.sessions).map((one) => [one.id, one])).values(),
    ]
    const days = unref(source.days) ?? []
    const slots = unref(source.slots) ?? []
    const rtl = locale.value === 'ar'
    busy.value = true
    try {
      if (format === 'xlsx') {
        const extras = source.extras ? source.extras(sessions) : {}
        await exportXlsx(sheets, {
          days,
          slots,
          t,
          dayName: (day) => dayName(day, locale.value),
          teachers: extras.teachers ?? [],
          rooms: extras.rooms ?? [],
          rtl,
          texts: {
            wholeWeek: t(`${KEY}.print.wholeWeek`),
            cornerTime: t('pages.coordinatorWeeklySchedule.grid.cornerTime'),
            cornerDay: t('pages.coordinatorWeeklySchedule.grid.daysCorner'),
            count: (count) => t(countKey(`${KEY}.lectures`, count, { zero: true }), { count }),
          },
          fileName,
        })
      } else if (format === 'ics') {
        const made = exportIcs(sessions, {
          term,
          name: [sheets[0].title, termTitle].filter(Boolean).join(' · '),
          describe:
            source.describe ??
            ((session) =>
              [session.section_name, session.room_name, session.instructor_name]
                .filter(Boolean)
                .join(' · ')),
          fileName,
        })
        if (!made) {
          toast.warning(t(`${KEY}.export.noDates`))
          return false
        }
      } else if (format === 'pdf') {
        await exportPdf(sheets, { days, slots, rtl, texts: sheetTexts(), fileName })
      } else {
        printSheets.value = pagedSheets(sheets)
        await nextTick()
        await document.fonts?.ready
        open.value = false
        printDrawnSheets()
        return true
      }
      open.value = false
      toast.success(t(`${KEY}.export.done.${format}`))
      return true
    } catch {
      printSheets.value = []
      toast.error(t(`${KEY}.export.failed`))
      return false
    } finally {
      busy.value = false
    }
  }

  onBeforeUnmount(() => document.body.classList.remove('ot-printing'))

  return { open, busy, printSheets, focusLabel, lists, run }
}
