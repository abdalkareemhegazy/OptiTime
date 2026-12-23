<template>
  <AppFilePanel
    :create-label="t(`${KEY}.save`)"
    :editor="turns"
    :eyebrow="t(`${KEY}.title`)"
    icon="bi bi-people"
    :part-of="() => 'card'"
    :parts="PARTS"
    :title="turns.target ? localName(turns.target.row, locale) : ''"
  >
    <template #card>
      <div class="ot-form">
        <p class="ot-note">
          <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.rule`) }}
        </p>

        <section class="ot-form__group">
          <header class="ot-form__head">
            <h3 class="ot-form__title">{{ t(`${KEY}.generator.title`) }}</h3>
            <p class="ot-form__hint">{{ t(`${KEY}.generator.hint`) }}</p>
          </header>
          <Transition name="ot-fold" mode="out-in">
            <TurnsBuilder v-if="turns.generator.open" :turns="turns" />
            <AppButton
              v-else
              class="start"
              icon="bi bi-magic"
              @click="turns.setGenerator('open', true)"
            >
              {{ t(`${KEY}.generator.open`) }}
            </AppButton>
          </Transition>
        </section>

        <section class="ot-form__group">
          <header class="ot-form__head">
            <h3 class="ot-form__title">{{ t(`${KEY}.listTitle`) }}</h3>
            <p class="ot-form__hint">
              {{
                factLine([
                  counted(`${M}.students`, turns.counts.eligible, { zero: true }),
                  turns.counting && t(`${KEY}.counting`),
                ])
              }}
            </p>
          </header>
          <TransitionGroup v-if="turns.rows.length" tag="ol" name="ot-list" class="ot-lines">
            <TurnLine
              v-for="(row, index) in turns.rows"
              :key="row.key"
              :index="index"
              :open="opened === row.key"
              :row="row"
              :turns="turns"
              @toggle="opened = opened === row.key ? '' : row.key"
            />
          </TransitionGroup>
          <p v-else class="ot-note">
            <i class="bi bi-people" aria-hidden="true"></i
            >{{ missing(`${KEY}.empty`, `${KEY}.emptyAdd`) }}
          </p>
          <p v-if="turns.counts.unmatched && turns.rows.length" class="ot-note is-warning">
            <i class="bi bi-person-exclamation" aria-hidden="true"></i>
            {{ counted(`${KEY}.unmatched`, turns.counts.unmatched, {}, { last: lastName }) }}
          </p>
          <AppButton
            v-if="turns.rows.length < turns.maxGroups"
            class="start"
            icon="bi bi-plus-lg"
            @click="add"
          >
            {{ t(`${KEY}.add`) }}
          </AppButton>
        </section>
      </div>
    </template>
  </AppFilePanel>
</template>

<script setup>
import { computed, ref } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppFilePanel from '@/components/common/AppFilePanel.vue'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import TurnLine from '@/features/semesters/ui/components/file/TurnLine.vue'
import TurnsBuilder from '@/features/semesters/ui/components/file/TurnsBuilder.vue'
import { factLine } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * A term's registration turns, changed: built by year at once, or a turn at a
 * time, each with when it opens and who belongs to it, and how many students
 * that is as it is written.
 */
const M = 'pages.semestersManagement'
const KEY = `${M}.turns`
const PARTS = [{ key: 'card', label: '' }]

const props = defineProps({
  /** The reactive object usePriorityGroups returns. */
  turns: { type: Object, required: true },
})

const { t, locale, counted, missing } = useTermWords()
const opened = ref('')

const lastName = computed(() => {
  const last = props.turns.rows.at(-1)
  return last ? localName(last, locale.value) : ''
})

/** A turn added opens, to be written. */
function add() {
  props.turns.addGroup()
  opened.value = props.turns.rows.at(-1)?.key ?? ''
}
</script>

<style scoped>
.start {
  justify-self: start;
}
</style>
