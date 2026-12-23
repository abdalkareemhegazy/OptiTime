<template>
  <div class="ot-about">
    <p class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.rule`) }}
    </p>
    <p v-if="view.closed" class="ot-note">
      <i class="bi bi-lock" aria-hidden="true"></i>{{ t(`${KEY}.closedNote`) }}
    </p>

    <RegisterWait v-if="windows.loading && !windows.windows.length" :rows="4" />
    <p v-else-if="windows.loadFailed" class="ot-note is-danger">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>{{ t(`${KEY}.loadFailed`) }}
      <AppButton size="small" variant="quiet" @click="windows.reload()">
        {{ t(`${M}.empty.retry`) }}
      </AppButton>
    </p>

    <ol v-else class="ot-lines">
      <AppLine
        v-for="line in windows.kinds"
        :key="line.type"
        :open="opened === line.type"
        @toggle="opened = opened === line.type ? '' : line.type"
      >
        <span class="ot-line__said">
          <b>{{ localName(line.kind, locale) }}</b>
          <small>{{ kindLine(line) }}</small>
        </span>
        <template #after>
          <span class="ot-badge" :class="LOOKS[stateOf(line)]">
            {{ t(`${KEY}.kindState.${stateOf(line)}`) }}
          </span>
        </template>

        <template #more>
          <p class="ot-form__hint is-full">
            <bdi>{{ aboutOf(line.kind) }}</bdi> {{ t(`${KEY}.holding.${line.kind.holding}`) }}
          </p>
          <p class="ot-form__hint is-full">{{ reachOf(line.kind) }}</p>

          <ul v-if="line.windows.length" class="ot-entries is-full">
            <li v-for="row in line.windows" :key="row.id" class="ot-entry">
              <span class="ot-entry__words">
                <b>{{ momentRange(row) }}</b>
                <small>{{ factLine([t(`${KEY}.state.${windowState(row)}`), row.notes]) }}</small>
              </span>
              <span v-if="windows.editable" class="ot-presses">
                <AppButton size="small" variant="quiet" @click="windows.edit(row)">
                  {{ t(`${KEY}.edit`) }}
                </AppButton>
                <AppButton
                  :loading="windows.busyId === row.id"
                  size="small"
                  variant="quiet"
                  @click="windows.toggle(row)"
                >
                  {{ t(`${KEY}.${row.is_active ? 'suspend' : 'resume'}`) }}
                </AppButton>
                <AppButton size="small" variant="danger" @click="windows.ask(row)">
                  {{ t(`${KEY}.delete`) }}
                </AppButton>
              </span>
            </li>
          </ul>

          <Transition name="ot-fold">
            <WindowForm
              v-if="windows.formOpen && windows.draft.type === line.type"
              :windows="windows"
            />
          </Transition>
          <Transition name="ot-fold">
            <KindForm v-if="kinds.editing === line.kind.id" :kinds="kinds" />
          </Transition>

          <span v-if="windows.editable || kinds.editable" class="ot-presses is-full">
            <AppButton
              v-if="mayAdd(line)"
              icon="bi bi-plus-lg"
              size="small"
              @click="windows.startNew(line.type)"
            >
              {{ t(`${KEY}.add`) }}
            </AppButton>
            <AppButton
              v-if="kinds.editable && kinds.editing !== line.kind.id"
              icon="bi bi-pencil"
              size="small"
              variant="quiet"
              @click="kinds.edit(line.kind)"
            >
              {{ t(`${KEY}.kinds.edit`) }}
            </AppButton>
            <AppButton
              v-if="kinds.editable && !line.kind.is_builtin"
              icon="bi bi-trash3"
              size="small"
              variant="danger"
              @click="kinds.ask(line.kind)"
            >
              {{ t(`${KEY}.kinds.delete`) }}
            </AppButton>
          </span>
        </template>
      </AppLine>
    </ol>

    <!-- A kind of academic affairs' own, written where the kinds are listed. -->
    <template v-if="kinds.editable && !windows.loadFailed">
      <Transition name="ot-fold">
        <KindForm v-if="kinds.editing === 'new'" :kinds="kinds" />
      </Transition>
      <AppButton
        v-if="kinds.editing !== 'new'"
        class="add"
        icon="bi bi-plus-lg"
        variant="quiet"
        @click="kinds.startNew()"
      >
        {{ t(`${KEY}.kinds.new`) }}
      </AppButton>
    </template>

    <AppAskDialog
      :busy="windows.removing"
      :cancel-label="t('common.actions.cancel')"
      :confirm-label="t(`${KEY}.ask.confirm`)"
      :error="windows.refusal"
      :facts="askedFacts"
      :name="askedName"
      :open="Boolean(windows.asked)"
      :text="askedText"
      thing-icon="bi bi-clock-history"
      :title="t(`${KEY}.ask.title`)"
      @cancel="windows.cancelAsk()"
      @confirm="windows.remove()"
    />
    <AppAskDialog
      :busy="kinds.removing"
      :cancel-label="t('common.actions.cancel')"
      :confirm-label="t(`${KEY}.kinds.ask.confirm`)"
      :error="kinds.refusal"
      :name="kinds.asked ? localName(kinds.asked, locale) : ''"
      :open="Boolean(kinds.asked)"
      :text="t(`${KEY}.kinds.ask.text`)"
      thing-icon="bi bi-collection"
      :title="t(`${KEY}.kinds.ask.title`)"
      @cancel="kinds.cancelAsk()"
      @confirm="kinds.remove()"
    />
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import AppButton from '@/components/common/AppButton.vue'
import AppLine from '@/components/common/AppLine.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import KindForm from '@/features/semesters/ui/components/details/KindForm.vue'
import WindowForm from '@/features/semesters/ui/components/details/WindowForm.vue'
import { sayMoment, windowState } from '@/features/semesters/lib/windows'
import { useSemesterWindows } from '@/features/semesters/model/composables/useSemesterWindows'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { useWindowKinds } from '@/features/semesters/model/composables/useWindowKinds'
import { factLine, listFormat } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * The windows a term's work opens in, a line for each kind of work: where it
 * stands, and opened, what it is, whom it reaches, its windows, each changed
 * or suspended there, and a new one written in place. Under the kinds, a kind
 * of the office's own is added.
 */
const M = 'pages.semestersManagement'
const KEY = `${M}.windows`
const LOOKS = {
  free: 'is-plain',
  open: 'is-success',
  waiting: 'is-info',
  shut: 'is-plain',
  none: 'is-plain',
  on: 'is-success',
  coming: 'is-info',
  over: 'is-plain',
}

/**
 * The words a kind is said in. Work whose screen keeps to its windows is free,
 * open or shut; any other kind shuts nothing, so only its windows are told of:
 * none yet, one on now, one to come, none ahead.
 */
const WORDS = {
  held: { none: 'free', open: 'open', upcoming: 'waiting', closed: 'shut' },
  told: { none: 'none', open: 'on', upcoming: 'coming', closed: 'over' },
}
const SAID = {
  held: { none: 'always', until: 'openUntil', from: 'opensOn' },
  told: { none: 'unseen', until: 'onUntil', from: 'startsOn' },
}
/** Whether a kind's screen keeps to its windows. */
const held = (kind) => kind?.holding === 'enforced'
const heldOf = (line) => (held(line.kind) ? 'held' : 'told')

const props = defineProps({ view: { type: Object, required: true } })

const { t, locale, counted } = useTermWords()
const { can } = useTerms()
const windows = useSemesterWindows({ can })
const kinds = useWindowKinds({ can, onAdded: kindAdded })
windows.openFor(props.view)
const opened = ref('')

/** One kind's standing, from its windows: none, one open now, one to come, or all past. */
function stateOf(line) {
  const states = line.windows.map((row) => windowState(row))
  const where = !states.length
    ? 'none'
    : ['open', 'upcoming'].find((state) => states.includes(state)) || 'closed'
  return WORDS[heldOf(line)][where]
}

/** A kind just added opens, its first window ready to be written. */
function kindAdded(kind) {
  opened.value = kind.code
  windows.startNew(kind.code)
}

/** A new window, unless one is being written for it or the kind is no longer offered. */
const mayAdd = (line) =>
  windows.editable && line.kind.is_active && !(windows.formOpen && windows.draft.type === line.type)

/** What is done in it, in the reader's language, the other's when only that was written (kept in its own direction). */
const aboutOf = (kind) =>
  (locale.value === 'ar' ? kind.about_ar : kind.about_en) || kind.about_ar || kind.about_en

/** Whose calendar it is on, and whether they are told. */
function reachOf(kind) {
  if (!kind.audiences.length) return t(`${KEY}.kinds.reachNone`)
  const list = listFormat(locale.value).format(
    kind.audiences.map((audience) => t(`${KEY}.kinds.audience.${audience}`)),
  )
  return t(`${KEY}.kinds.${kind.announces ? 'reachTold' : 'reach'}`, { list })
}

/** The window asked about: its kind's name, what deleting it does, then when it opens and closes. */
const askedKind = computed(() => {
  const row = windows.asked
  return row ? windows.kinds.find((line) => line.type === row.type)?.kind : null
})
const askedName = computed(() => (askedKind.value ? localName(askedKind.value, locale.value) : ''))
const askedText = computed(() => t(`${KEY}.ask.${held(askedKind.value) ? 'text' : 'textTold'}`))
const askedFacts = computed(() => {
  const row = windows.asked
  if (!row) return []
  return [
    { icon: 'bi bi-door-open', label: t(`${KEY}.ask.opens`), at: row.starts_at },
    { icon: 'bi bi-door-closed', label: t(`${KEY}.ask.closes`), at: row.ends_at },
  ].map(({ at, ...fact }) => ({ ...fact, value: sayMoment(at, locale.value) }))
})

const momentRange = (row) =>
  t(`${M}.range`, {
    from: sayMoment(row.starts_at, locale.value),
    to: sayMoment(row.ends_at, locale.value),
  })

/** How many windows a kind has, the one open now or the next to open, and whether it is still offered. */
function kindLine(line) {
  const said = SAID[heldOf(line)]
  const retired = line.kind.is_active ? '' : t(`${KEY}.kinds.retired`)
  if (!line.windows.length) return factLine([t(`${KEY}.${said.none}`), retired])
  const open = line.windows.find((row) => windowState(row) === 'open')
  const next = line.windows.find((row) => windowState(row) === 'upcoming')
  const when = open
    ? t(`${KEY}.${said.until}`, { until: sayMoment(open.ends_at, locale.value) })
    : next
      ? t(`${KEY}.${said.from}`, { from: sayMoment(next.starts_at, locale.value) })
      : ''
  return factLine([counted(`${KEY}.count`, line.windows.length), when, retired])
}
</script>

<style scoped>
.add {
  justify-self: start;
}
</style>
