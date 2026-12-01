<template>
  <ul class="strip" :style="{ '--role': color }">
    <li
      v-for="(domain, index) in domains"
      :key="domain.key"
      class="strip__item"
      :class="{ 'is-empty': !domain.granted }"
      :style="{ '--i': index, '--fill': fillOf(domain) }"
      :title="`${domainName(domain.key)} · ${domain.granted}/${domain.total}`"
    >
      <span class="strip__bar" aria-hidden="true"><span class="strip__fill"></span></span>
      <i :class="[domain.icon, 'strip__icon']" aria-hidden="true"></i>
      <span class="visually-hidden"
        >{{ domainName(domain.key) }}: {{ domain.granted }}/{{ domain.total }}</span
      >
    </li>
  </ul>
</template>

<script setup>
import { useCatalogLabels } from '@/features/roles/lib/useCatalogLabels'

/** One bar per area of the system, filled by how much of it the role can use. */
defineProps({
  domains: { type: Array, required: true },
  color: { type: String, required: true },
})

const { domainName } = useCatalogLabels()

function fillOf(domain) {
  if (!domain.total || !domain.granted) return 0
  // Any access at all stays visible as a sliver.
  return Math.max(0.12, domain.granted / domain.total)
}
</script>

<style scoped>
.strip {
  display: grid;
  grid-auto-flow: column;
  grid-auto-columns: minmax(0, 1fr);
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.strip__item {
  display: grid;
  justify-items: center;
  gap: 6px;
  cursor: default;
}

.strip__bar {
  position: relative;
  width: 100%;
  max-width: 22px;
  height: 34px;
  border-radius: 7px;
  background: color-mix(in srgb, var(--role) 9%, var(--ot-surface-3));
  overflow: hidden;
}

.strip__fill {
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: linear-gradient(180deg, color-mix(in srgb, var(--role) 70%, #fff), var(--role));
  transform: scaleY(var(--fill));
  transform-origin: bottom center;
  animation: grow 900ms var(--ot-ease-out) both;
  animation-delay: calc(220ms + var(--i) * 60ms);
}

@keyframes grow {
  from {
    transform: scaleY(0);
  }
}

.strip__icon {
  font-size: 12px;
  color: var(--role);
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.strip__item.is-empty .strip__icon {
  color: var(--ot-text-faint);
  opacity: 0.6;
}

.strip__item:hover .strip__icon {
  transform: translateY(-2px) scale(1.15);
}
</style>
