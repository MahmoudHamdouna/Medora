<script setup lang="ts">
import { t } from '../utils/site'
</script>

<template>
  <div class="slot-loading" role="status">
    {{t('جارٍ تحميل الأوقات…','Loading available times…')}}
    <div aria-hidden="true">
      <span v-for="n in 8" :key="n"/>
    </div>
  </div>
</template>

<style scoped>
.slot-loading { color:var(--muted); font-size:.95rem }
.slot-loading div { display:grid; grid-template-columns:repeat(auto-fill,minmax(72px,1fr)); gap:8px; margin-top:12px }
.slot-loading span { height:44px; background:var(--brand-surface); border-radius:10px }
@media(prefers-reduced-motion:no-preference) {
  .slot-loading span { animation:reading 1.1s ease-in-out infinite alternate }
  @keyframes reading { to { background:#d5dffa } }
}
</style>
