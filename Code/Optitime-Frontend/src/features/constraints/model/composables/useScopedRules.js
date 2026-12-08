import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { constraintsService } from '@/features/constraints/api/constraints.service'
import {
  blankRule,
  blankValue,
  fromServer,
  ruleIssue,
  toPayload,
} from '@/features/constraints/lib/scopedRules'

const KEY = 'pages.constraintsManagement.scoped'

/**
 * The rules that belong to one thing, while they are being edited.
 *
 * They are saved by their own call rather than with the rest of the settings,
 * because they are their own list on the server — but the page saves both
 * together, so the coordinator sees one "save" and not two.
 */
export function useScopedRules() {
  const { t } = useI18n()

  const rules = ref([])
  /** What the server last gave us, to tell a change from a reload. */
  const saved = ref('[]')
  const catalogue = ref({})
  const loading = ref(false)
  const loadError = ref('')
  const fieldErrors = ref({})

  const dirty = computed(() => JSON.stringify(rules.value.map(toPayload)) !== saved.value)

  /** Rules that are not finished enough to be saved, by their row key. */
  const issues = computed(() => {
    const found = {}
    for (const rule of rules.value) {
      const issue = ruleIssue(rule, catalogue.value)
      if (issue) found[rule.key] = t(`${KEY}.issues.${issue}`)
    }
    return found
  })

  const valid = computed(() => Object.keys(issues.value).length === 0)

  function adopt(answer) {
    rules.value = (answer.rules ?? []).map(fromServer)
    catalogue.value = answer.catalogue ?? {}
    saved.value = JSON.stringify(rules.value.map(toPayload))
    fieldErrors.value = {}
  }

  async function load() {
    if (loading.value) return
    loading.value = true
    loadError.value = ''
    try {
      adopt(await constraintsService.getScopedRules())
    } catch (error) {
      // The reason belongs in the console; the panel says one plain line.
      console.warn('[scoped rules] could not be loaded', error)
      loadError.value = t(`${KEY}.loadFailed`)
    } finally {
      loading.value = false
    }
  }

  function add(ruleKey) {
    rules.value = [...rules.value, blankRule(ruleKey)]
  }

  function remove(key) {
    rules.value = rules.value.filter((rule) => rule.key !== key)
  }

  function update(key, changes) {
    rules.value = rules.value.map((rule) => {
      if (rule.key !== key) return rule
      const next = { ...rule, ...changes }
      // Changing what a rule is starts its settings afresh: the old numbers
      // would mean nothing under the new rule.
      if (changes.rule_key && changes.rule_key !== rule.rule_key) {
        next.value = blankValue(changes.rule_key)
        const allowed = catalogue.value[changes.rule_key]?.scopes ?? []
        if (!allowed.includes(next.scope_type)) {
          next.scope_type = allowed[0] ?? 'global'
          next.scope_id = null
          next.scope_name = ''
        }
      }
      // And changing what it is about drops the thing it named.
      if (changes.scope_type && changes.scope_type !== rule.scope_type) {
        next.scope_id = null
        next.scope_name = ''
        next.orphaned = false
      }
      return next
    })
  }

  function setValue(key, changes) {
    rules.value = rules.value.map((rule) =>
      rule.key === key ? { ...rule, value: { ...rule.value, ...changes } } : rule,
    )
  }

  function reset() {
    const previous = JSON.parse(saved.value)
    rules.value = previous.map(fromServer)
  }

  /** @returns {Promise<boolean>} whether the list is now what is on the server */
  async function save() {
    if (!dirty.value) return true
    if (!valid.value) return false
    try {
      adopt(await constraintsService.updateScopedRules(rules.value.map(toPayload)))
      return true
    } catch (error) {
      console.warn('[scoped rules] could not be saved', error)
      const server = error?.data?.errors ?? {}
      // The server names rows by position; the screen names them by row.
      fieldErrors.value = Object.fromEntries(
        Object.entries(server).map(([path, message]) => {
          const at = Number(/^rules\.(\d+)\./.exec(path)?.[1] ?? -1)
          const row = rules.value[at]
          return [row?.key ?? path, Array.isArray(message) ? message[0] : `${message}`]
        }),
      )
      return false
    }
  }

  return {
    rules,
    catalogue,
    loading,
    loadError,
    dirty,
    valid,
    issues,
    fieldErrors,
    load,
    add,
    remove,
    update,
    setValue,
    reset,
    save,
  }
}
