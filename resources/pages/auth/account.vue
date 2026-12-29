<script setup lang="ts">
import { Mail, LockKeyhole, Globe2, ArrowRight, Eye, EyeOff, ArrowLeft, UserRound, Stethoscope } from '@lucide/vue'
import { arabic, t, message, specialties, specialty } from '../../utils/site'
import { useForm, usePage } from '@inertiajs/vue3'

const props=defineProps<{register:boolean}>()
const params=new URL(usePage().url,location.origin).searchParams
const query=params.get('q')?.slice(0,160)||''
const suffix=query?'?q='+encodeURIComponent(query):''
const form=useForm({first_name:'',last_name:'',email:'',password:'',gender:'male',role:props.register && params.get('role')==='doctor'?'doctor':'patient',speciality:'cardiologist',qualification:''})
const professional=ref(false)
const visible=ref(false)
const doctor=computed(()=>props.register && form.role==='doctor')
const title=computed(()=>!props.register?t('تسجيل الدخول','Sign in'):professional.value?t('البيانات المهنية','Professional details'):t('إنشاء حساب','Create an account'))
const photo=computed(()=>doctor.value?'story3.webp':'care.webp')
const heading=ref<HTMLElement>()
const capsLock=ref(false)
function updateCapsLock(event:KeyboardEvent){
  capsLock.value=event.getModifierState('CapsLock')
}
watch(professional,async()=>{
  visible.value=false
  capsLock.value=false
  await nextTick()
  heading.value?.focus({preventScroll:true})
  window.scrollTo({top:0,behavior:'instant'})
})
function submit(){
  if(form.processing) return
  if(doctor.value&&!professional.value){
    professional.value=true
    form.clearErrors()
    return
  }
  form.transform(data=>props.register?data:{email:data.email,password:data.password})
    .post((props.register?'/register':'/login')+suffix,{
      onError(errors){
        if(errors.email||errors.password||errors.first_name||errors.last_name) professional.value=false
        nextTick(()=>document.querySelector<HTMLInputElement>('.account input[aria-invalid=true]')?.focus())
      }
    })
}
</script>
<template>
  <main class="account" :class="{register}">
    <header>
      <brand-mark/>
      <div class="tools">
        <router-link class="back" href="/"><ArrowLeft class="arrow" :size="17"/>{{t('الرئيسية','Home')}}</router-link>
        <button class="language" @click="arabic=!arabic"><Globe2 :size="17"/>{{t('English','العربية')}}</button>
      </div>
    </header>
    <section class="entry" aria-labelledby="account-title">
      <div class="content">
        <h1 id="account-title" tabindex="-1" ref="heading">{{title}}</h1>
        <p v-if="register && !$page.props.registrationReady" role="alert">{{t('التسجيل متوقف مؤقتًا لحين تفعيل البريد الإلكتروني.','Registration is paused until email verification is available.')}}</p>
        <p v-else-if="register && $page.props.portfolio && !professional">{{t('استخدم بريدك لتفعيل الحساب واسمًا مستعارًا للتجربة. تُحفظ بيانات الحساب والحجوزات.','Use your email to activate your account and a fictional name to explore. Accounts and bookings are saved.')}}</p>
        <p v-else-if="doctor">{{professional?t('أضف مؤهلاتك ثم أكّد بريدك قبل رفع مستنداتك.','Add your qualifications, then verify your email before uploading documents.'):t('ابدأ ببيانات حسابك، ثم أضف معلوماتك المهنية.','Start with your account, then add professional details.')}}</p>
        <p v-else-if="query">{{t('تابع البحث عن','Continue your search for')}} <bdi>«{{specialty(query)}}»</bdi> {{register?t('بعد إنشاء الحساب.','after registration.'):t('بعد تسجيل الدخول.','after signing in.')}}</p>
        <p v-else>{{register?t('اختر نوع الحساب وأدخل بياناتك.','Choose your account type and enter your details.'):t('أهلًا بعودتك، سجّل الدخول للمتابعة.','Welcome back. Sign in to continue.')}}</p>
        <ol v-if="doctor" class="steps" :aria-label="t('خطوات التسجيل','Registration steps')">
          <li v-for="(label,i) in [t('الحساب','Account'),t('المهنة','Profession'),t('المستندات','Documents')]" :key="i" :aria-current="i===Number(professional)?'step':undefined" :class="{done:professional&&i===0}">
            <span>{{i+1}}</span>{{label}}
          </li>
        </ol>
        <p v-if="!register && $page.props.account_status==='reset'" role="status">{{t('تم حفظ كلمة المرور. سجّل الدخول للمتابعة.','Password saved. Sign in to continue.')}}</p>
        <form v-if="!register || $page.props.registrationReady" :key="String(professional)" class="fields" :aria-busy="form.processing" @submit.prevent="submit">
          <template v-if="register">
            <template v-if="!professional">
              <div class="switch" :class="{doctor}" role="group" :aria-label="t('نوع الحساب','Account type')">
                <button type="button" :aria-pressed="form.role==='patient'" @click="form.role='patient'"><UserRound :size="17"/>{{t('مريض','Patient')}}</button>
                <button type="button" :aria-pressed="form.role==='doctor'" @click="form.role='doctor'"><Stethoscope :size="17"/>{{t('طبيب','Doctor')}}</button>
              </div>
              <div class="pair">
                <label>{{t('الاسم الأول','First name')}}<input v-model="form.first_name" autocomplete="given-name" maxlength="120" required></label>
                <label>{{t('اسم العائلة','Last name')}}<input v-model="form.last_name" autocomplete="family-name" maxlength="120" required></label>
              </div>
              <label>{{t('الجنس','Gender')}}<select v-model="form.gender"><option value="male">{{t('ذكر','Male')}}</option><option value="female">{{t('أنثى','Female')}}</option></select></label>
            </template>
            <template v-else>
              <label>{{t('التخصص','Specialty')}}<select v-model="form.speciality"><option v-for="[key,ar,en] in specialties" :key="key" :value="key">{{t(ar,en)}}</option></select></label>
              <label>{{t('المؤهلات','Qualifications')}}<textarea v-model.trim="form.qualification" required maxlength="5000" rows="5"/></label>
            </template>
          </template>
          <template v-if="!professional">
            <label>{{t('البريد الإلكتروني','Email address')}}<span class="field-icon"><Mail :size="19"/><input type="email" :aria-invalid="!!form.errors.email" maxlength="255" autocomplete="email" placeholder="name@example.com" dir="ltr" v-model.trim="form.email" required></span></label>
            <div class="password">
              <small v-if="capsLock" class="caps-warning" role="status">{{t('مفتاح الأحرف الكبيرة مفعّل','Caps Lock is on')}}</small>
              <label for="password">{{t('كلمة المرور','Password')}}</label>
              <div class="field-icon"><LockKeyhole :size="19"/><input id="password" dir="ltr" @keyup="updateCapsLock" @keydown="updateCapsLock" @blur="capsLock=false" :aria-invalid="!!form.errors.password" :type="visible?'text':'password'" :autocomplete="register?'new-password':'current-password'" v-model="form.password" :minlength="register?8:undefined" :maxlength="register?72:undefined" required>
              <button type="button" aria-controls="password" :aria-label="visible?t('إخفاء كلمة المرور','Hide password'):t('إظهار كلمة المرور','Show password')" @click="visible=!visible"><EyeOff v-if="visible" :size="19"/><Eye v-else :size="19"/></button></div>
            </div>
            <router-link v-if="!register" class="textlink forgot" href="/forgot-password">{{t('نسيت كلمة المرور؟','Forgot your password?')}}</router-link>
            <small v-if="register">{{t('استخدم 8 أحرف على الأقل.','Use at least 8 characters.')}}</small>
          </template>
          <button v-else type="button" class="textlink" @click="professional=false">{{t('الرجوع لبيانات الحساب','Back to account details')}}</button>
          <p v-if="form.hasErrors" role="alert">{{message(form.errors)}}</p>
          <button class="btn" :disabled="form.processing">{{form.processing?t('يرجى الانتظار…','Please wait…'):doctor?(professional?t('إنشاء الحساب وتأكيد البريد','Create account and verify email'):t('التالي','Next')):register?t('إنشاء حساب','Register'):t('دخول','Sign in')}}<ArrowRight class="arrow" :size="18"/></button>
        </form>
        <div class="other">
          {{register?t('لديك حساب؟','Already registered?'):t('ليس لديك حساب؟','New to Medora?')}}
          <router-link class="textlink" :href="(register?'/login':'/register')+suffix">{{register?t('سجّل الدخول','Sign in'):t('أنشئ حسابًا','Create an account')}}</router-link>
        </div>
      </div>
    </section>
    <aside aria-hidden="true">
      <img :key="photo" :src="'/care/'+photo" fetchpriority="high" alt="">
      <div class="caption">
        <svg viewBox="0 0 420 130" fill="none">
          <path pathLength="1" d="M2 115 C125 146 245 41 199 15 C155 -9 156 71 221 83 C254 58 263 7 231 19 C189 38 240 123 418 50" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
        </svg>
        <h2 :key="photo" v-if="doctor">{{t('وقت أكثر','More time')}}<br><span>{{t('لمرضاك.','for your patients.')}}</span></h2>
        <h2 :key="photo" v-else-if="register">{{t('رحلة رعايتك','Your care journey')}}<br><span>{{t('تبدأ هنا.','starts here.')}}</span></h2>
        <h2 v-else>{{t('رعاية تبدأ بك،','Care that starts')}}<br><span>{{t('وتستمرّ معك.','and stays with you.')}}</span></h2>
      </div>
    </aside>
  </main>
</template>
<style scoped src="../../css/account.css"></style>
