<template>
  <AppButton icon="bi bi-question-circle" @click="open = true">
    {{ t('common.register.guide.press') }}
  </AppButton>

  <AppSidePanel
    :open="open"
    icon="bi bi-lightbulb"
    tone="info"
    :eyebrow="eyebrow"
    :title="t(`${base}.title`)"
    :close-label="t('common.actions.close')"
    @close="open = false"
  >
    <div class="guide">
      <p class="guide__intro">{{ t(`${base}.intro`) }}</p>

      <ol class="guide__steps">
        <li v-for="(key, index) in steps" :key="key" class="guide__step" :style="{ '--i': index }">
          <h3 class="guide__title">{{ t(`${base}.steps.${key}.title`) }}</h3>
          <p class="guide__text">{{ t(`${base}.steps.${key}.text`) }}</p>
        </li>
      </ol>

      <section v-if="terms.length" class="guide__terms">
        <h3 class="guide__heading">{{ t(`${base}.termsTitle`) }}</h3>
        <dl class="ot-facts">
          <div
            v-for="(term, index) in terms"
            :key="term.label"
            class="ot-facts__item"
            :style="{ '--i': steps.length + index }"
          >
            <dt>
              <span class="ot-badge" :class="term.look">{{ term.label }}</span>
            </dt>
            <dd>{{ term.text }}</dd>
          </div>
        </dl>
      </section>
    </div>
  </AppSidePanel>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'

/**
 * How a page works, for whoever opens it the first time: a press in its head
 * («شرح الصفحة») opening a sheet beside the page with what the page is for,
 * its work in numbered steps, each named as the page names its presses and
 * tabs, and what the words its lines are marked with mean.
 *
 * The words are the page's own, under `base`: `title`, `intro`,
 * `steps.<key>.title` and `.text` for each of `steps`, and `termsTitle` when
 * there are `terms`.
 */
defineProps({
  /** Where the page keeps the guide's words, such as `pages.knowledgeBase.guide`. */
  base: { type: String, required: true },
  /** The steps' keys, in their order. */
  steps: { type: Array, required: true },
  /** The marks its lines carry, each `{ label, look, text }` (`look` a badge's class). */
  terms: { type: Array, default: () => [] },
  /** The page's name, over the title. */
  eyebrow: { type: String, default: '' },
})

const { t } = useI18n()
const open = ref(false)
</script>

<style scoped>
.guide {
  display: grid;
  gap: var(--ot-s-6);
}

.guide__intro {
  margin: 0;
  font-size: var(--ot-t-md);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
}

/* The steps down a hairline, each number on it, as the margin of a ruled page. */
.guide__steps {
  display: grid;
  gap: var(--ot-s-5);
  margin: 0;
  padding: 0;
  list-style: none;
  counter-reset: step;
}

.guide__step {
  position: relative;
  display: grid;
  gap: var(--ot-s-1);
  padding-inline-start: calc(var(--ot-control-sm) + var(--ot-s-4));
  counter-increment: step;
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(var(--ot-d-fast) + min(var(--i, 0), 10) * 40ms);
}

.guide__step::before {
  content: counter(step);
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 0;
  display: grid;
  place-items: center;
  inline-size: var(--ot-control-sm);
  block-size: var(--ot-control-sm);
  border-radius: 50%;
  background: var(--ot-info-wash);
  color: var(--ot-info);
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.guide__step:not(:last-child)::after {
  content: '';
  position: absolute;
  inset-block: var(--ot-control-sm) calc(var(--ot-s-5) * -1);
  inset-inline-start: calc(var(--ot-control-sm) / 2);
  border-inline-start: 1px solid var(--ot-border-soft);
}

.guide__title,
.guide__heading {
  margin: 0;
  font-size: var(--ot-t-base);
  font-weight: 700;
  color: var(--ot-text);
}

.guide__title {
  padding-block-start: var(--ot-s-1);
}

.guide__text {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.guide__terms {
  display: grid;
  gap: var(--ot-s-3);
}

/* What a mark means reads as a sentence, not as a value. */
.guide__terms .ot-facts__item > dd {
  font-weight: 400;
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}
</style>
