<script setup lang="ts">
import { router,usePage } from '@inertiajs/vue3'
import { CalendarCheck, Globe2, Menu, X, LogOut } from '@lucide/vue'
import { arabic, t, visitor } from '../utils/site'
const open=ref(false)
const menuButton=ref<HTMLButtonElement>()
const mast=ref<HTMLElement>()
const section=ref('')
async function toggleMenu(){
  open.value = !open.value
  if (!open.value) return
  await nextTick()
  mast.value?.querySelector<HTMLElement>('#main-nav a')?.focus({preventScroll:true})
}
const page=usePage()
const homePage=computed(()=>page.url.split(/[?#]/)[0]==='/')
function outside(event:Event){
  const target = event.target as Node
  if (open.value && !mast.value?.querySelector('nav')?.contains(target) && !menuButton.value?.contains(target)) open.value=false
}
function trackSection(){
  if(!homePage.value || visitor.value){section.value='';return}
  if(window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2 && window.scrollY>0){
    section.value='faq'
    return
  }
  const active=['specialties','how','doctors','faq'].filter(id=>(document.getElementById(id)?.getBoundingClientRect().top??Infinity)<=140)
  section.value=active.at(-1)||''
}
function closeMenu(){
  if(open.value){open.value=false;menuButton.value?.focus()}
}
onMounted(()=>{
  document.addEventListener('pointerdown',outside)
  document.addEventListener('focusin',outside)
  window.addEventListener('resize',trackSection)
  window.addEventListener('scroll',trackSection,{passive:true})
  trackSection()
})
onUnmounted(()=>{
  document.removeEventListener('pointerdown',outside)
  document.removeEventListener('focusin',outside)
  window.removeEventListener('resize',trackSection)
  window.removeEventListener('scroll',trackSection)
})
watch(()=>page.url,()=>{open.value=false;nextTick(trackSection)})
const links=computed(()=>{
  const home=['/',t('الرئيسية','Home')]
  const profile=['/profile',t('ملفي الشخصي','My profile')]
  switch(visitor.value?.role){
    case 'patient':return [['/dashboard',t('لوحتي','Dashboard')],['/doctors',t('دليل الأطباء','Doctors')],['/appointments',t('مواعيدي','Appointments')],['/records',t('ملفي الطبي','Health record')],profile]
    case 'doctor':return [home,...(page.props.doctor_approved?[['/appointments',t('المواعيد','Appointments')]]:[]),['/verification',t('الاعتماد','Verification')],profile]
    case 'staff':return [home,['/desk',t('إدارة العيادة','Clinic desk')],profile]
    case 'admin':return [home,profile]
    default:return [home,['/#specialties',t('التخصصات','Specialties')],['/#how',t('كيف نعمل؟','How it works')],['/#doctors',t('للأطباء','For doctors')],['/#faq',t('الأسئلة الشائعة','FAQ')]]
  }
})
function active(path:string){
  if(path==='/' && homePage.value)return !section.value
  const current=page.url.split(/[?#]/)[0]
  return (path==='/appointments' && page.component==='records/visit') || current===path||(path!=='/' && current.startsWith(path+'/'))
}
</script>
<template>
  <header ref="mast" class="mast" :class="{landing:homePage}" @keydown.esc="closeMenu">
    <div class="wrap bar">
      <brand-mark/>
      <nav id="main-nav" :class="{open}" @click="open=false" :aria-label="t('القائمة','Navigation')">
        <div v-if="visitor" class="menu-identity">
          <bdi>{{visitor.name}}</bdi>
        </div>
        <template v-for="[url,name] in links" :key="url">
          <a v-if="url.includes('#')" :href="url" :aria-current="url==='/#'+section?'location':undefined">{{name}}</a>
          <router-link v-else :href="url" :aria-current="active(url)?'page':undefined">{{name}}</router-link>
        </template>
        <a v-if="visitor?.role==='admin'" href="/admin">{{t('الإدارة','Admin')}}</a>
        <router-link v-if="homePage && !visitor" class="menu-login" href="/login">{{t('تسجيل الدخول','Sign in')}}</router-link>
        <router-link class="mobile-action" v-if="!visitor" href="/register">{{t('إنشاء حساب','Register')}}</router-link>
        <button class="mobile-action sign-out" v-else @click="router.delete('/logout')"><LogOut :size="17"/>{{t('خروج','Sign out')}}</button>
      </nav>
      <div class="actions">
        <visit-bell v-if="visitor && ['patient','doctor'].includes(visitor.role)"/>
        <button :aria-label="t('English','العربية')" class="language" @click="arabic=!arabic"><Globe2 :size="18"/>{{ t('EN','العربية') }}</button>
        <template v-if="!visitor">
          <router-link class="login" href="/login">{{t('تسجيل الدخول','Sign in')}}</router-link>
          <a v-if="homePage" href="#search" class="btn booking"><CalendarCheck :size="18"/>{{t('ابدأ الحجز','Book a visit')}}</a>
          <router-link v-else class="btn" href="/register">{{t('إنشاء حساب','Register')}}</router-link>
        </template>
        <button v-else class="btn" @click="router.delete('/logout')"><LogOut :size="16"/>{{ t('خروج','Sign out') }}</button>
        <button ref="menuButton" aria-controls="main-nav" class="hamburger" @click="toggleMenu" :aria-expanded="open" :aria-label="t('القائمة','Menu')"><X v-if="open"/><Menu v-else/></button>
      </div>
    </div>
  </header>
</template>

<style scoped>
.landing{position:sticky;top:0}
.mast .bar{gap:18px}
nav{gap:clamp(14px,1.7vw,28px)}
@media(min-width:981px) and (max-width:1199px){
  .mast .bar{gap:12px}
  .bar nav,.bar .actions{font-size:.91rem;gap:12px}
  .mast .brand{font-size:24px}
  .btn{padding-inline:15px}
}
@media(max-width:980px){
  nav.open{
    grid-template-columns:minmax(0,1fr);gap:2px;padding:12px var(--gutter) 18px;
    box-shadow:0 16px 28px -16px #111e5033;border-block-start:1px solid var(--line)
  }
  nav.open :is(a,button,.menu-identity){
    display:flex;align-items:center;gap:8px;min-height:46px;width:100%;
    padding-inline:14px;border-radius:10px;font-size:1rem;white-space:normal;overflow-wrap:anywhere
  }
  nav.open .menu-identity{color:var(--muted);font-size:.9rem;border-bottom:1px solid var(--line);border-radius:0;margin-bottom:6px}
  nav [aria-current]{background:var(--brand-surface);font-weight:600}
  nav [aria-current]::after{inset:12px auto;inset-inline-start:0;width:3px;height:auto}
  nav.open .sign-out{color:var(--danger)}
  .hamburger{min-width:40px}
  .language{min-height:44px;min-width:30px;justify-content:center}
  .mast:not(.landing){position:sticky;top:0}
  @media(prefers-reduced-motion:no-preference){
    nav.open{animation:menu-open .2s ease-out}
    @keyframes menu-open{from{opacity:0;translate:0 -6px}}
  }
}
@media(max-width:380px){.mast .bar{gap:6px}}

.menu-login,.menu-identity{display:none}
@media(min-width:741px){nav.open .mobile-action{display:none}}
.landing .booking{gap:10px}
@media(max-width:980px){
  .landing .login{display:none}
  nav.open .menu-login{display:flex}
  .landing .actions .booking{display:flex;min-height:40px;padding-inline:13px;gap:6px}
}
@media(max-width:460px){
  .landing .brand{font-size:20px}
  .landing .actions{gap:9px}
  .landing .actions .booking{padding-inline:10px;font-size:12px}
}
@media(max-width:365px){
  .landing .actions .booking svg{display:none}
  .landing .brand{font-size:17px}
  .landing .actions{gap:5px}
  .landing .actions .booking{padding-inline:8px}
}
</style>
