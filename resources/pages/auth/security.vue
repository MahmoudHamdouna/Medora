<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3'
import { ArrowLeft, Globe2, ArrowRight } from '@lucide/vue'
import { arabic, t } from '../../utils/site'

const props = defineProps<{ mode: 'verify' | 'forgot' | 'reset' }>()
const page = usePage()
const params = new URLSearchParams(location.hash.slice(1))
function refreshLink() {
  if (props.mode === 'reset' && location.pathname === '/reset-password' && location.hash.includes('token=')) {
    location.reload()
  }
}
onMounted(() => window.addEventListener('hashchange', refreshLink))
onUnmounted(() => window.removeEventListener('hashchange', refreshLink))
const invite = params.get('invite') === '1'
const form = useForm({
  email: params.get('email') || '', token: params.get('token') || '',
  code: '', password: '', password_confirmation: '',
})
const resend = useForm({})
const verify = props.mode === 'verify'
const reset = props.mode === 'reset'
const missing = reset && (!form.token || !form.email)
const title = computed(() => verify ? t('تأكيد بريدك الإلكتروني', 'Verify your email')
  : reset ? (invite ? t('تفعيل حساب الفريق', 'Activate your team account') : t('كلمة مرور جديدة', 'New password'))
  : t('نسيت كلمة المرور؟', 'Forgot your password?'))
const status = computed(() => page.props.account_status)
const unavailable = computed(() => form.errors.delivery || resend.errors.delivery || status.value === 'unavailable')
function submit() {
  if (form.processing) return
  form.transform(data => verify ? { code: data.code } : reset
    ? { email: data.email, token: data.token, password: data.password, password_confirmation: data.password_confirmation }
    : { email: data.email })
    .post(verify ? '/verify-email' : reset ? '/reset-password' : '/forgot-password', {
      onError: () => form.reset('code', 'password', 'password_confirmation'),
    })
}
</script>

<template>
  <main class="account security">
    <header>
      <brand-mark/>
      <div class="tools">
        <router-link class="back" href="/"><ArrowLeft class="arrow" :size="17"/>{{ t('الرئيسية','Home') }}</router-link>
        <button class="language" @click="arabic=!arabic"><Globe2 :size="17"/>{{t('English','العربية')}}</button>
      </div>
    </header>
    <section class="entry" aria-labelledby="security-title">
      <div class="content">
        <h1 id="security-title">{{title}}</h1>
        <p v-if="verify">{{t('أدخل رمز التحقق المكوّن من 6 أرقام لبريدك','Enter the six-digit code for')}} <bdi>{{page.props.auth.user.email}}</bdi></p>
        <p v-else-if="missing || form.errors.token" role="alert">{{t('الرابط غير صالح أو انتهت صلاحيته. اطلب رابطًا جديدًا.','This link is invalid or expired. Request a new one.')}}</p>
        <p v-else-if="reset">{{t('اختر كلمة مرور من 8 أحرف على الأقل لحسابك','Choose at least 8 characters for')}} <bdi>{{form.email}}</bdi></p>
        <p v-else-if="status==='requested'" role="status">{{t('إذا كان البريد مسجّلًا، ستصلك رسالة برابط صالح لساعة. تفقّد البريد غير المرغوب فيه أيضًا.','If your address is registered, look for a one-hour link in your inbox or spam folder.')}}</p>
        <p v-else>{{t('أدخل البريد المرتبط بحسابك لتستلم رابط إعادة التعيين.','Enter your account email to request a reset link.')}}</p>

        <form v-if="!missing && !form.errors.token && status!=='requested'" class="fields" @submit.prevent="submit">
          <template v-if="verify">
            <label>{{t('رمز التحقق','Verification code')}}
              <input class="code" dir="ltr" autocomplete="one-time-code" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="000000" v-model.trim="form.code" required>
            </label>
            <small role="status" v-if="status==='sent'">{{t('أرسلنا الرمز إلى بريدك. تنتهي صلاحيته بعد 10 دقائق.','Code sent. It expires in 10 minutes.')}}</small>
          </template>
          <template v-else-if="reset">
            <label>{{t('كلمة المرور الجديدة','New password')}}<input dir="ltr" v-model="form.password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
            <label>{{t('تأكيد كلمة المرور','Confirm password')}}<input dir="ltr" v-model="form.password_confirmation" type="password" autocomplete="new-password" minlength="8" maxlength="72" required></label>
          </template>
          <label v-else>{{t('البريد الإلكتروني','Email address')}}<input dir="ltr" v-model.trim="form.email" type="email" placeholder="name@example.com" maxlength="255" autocomplete="email" required></label>
          <p v-if="unavailable" role="alert">{{t('خدمة البريد غير متاحة حاليًا. جرّب لاحقًا.','Email delivery is currently unavailable. Try again later.')}}</p>
          <p v-else-if="form.hasErrors" role="alert">{{verify?t('تحقق من الرمز أو اطلب رمزًا جديدًا.','Check the code or request another one.'):reset?t('تأكّد من تطابق كلمتي المرور وطولهما.','Check the password length and confirmation.'):t('تحقّق من بريدك الإلكتروني.','Check your email address.')}}</p>
          <button class="btn" :disabled="form.processing || resend.processing">
            {{verify?t('تأكيد البريد','Verify email'):reset?t('حفظ كلمة المرور','Save password'):t('إرسال الرابط','Send reset link')}}<ArrowRight class="arrow" :size="18"/>
          </button>
        </form>
        <div class="other">
          <template v-if="verify">
            <button class="textlink" :disabled="resend.processing || form.processing" @click="form.clearErrors(); resend.post('/verify-email/resend')">{{t('إرسال رمز التحقق','Send verification code')}}</button>
            <router-link href="/profile">{{t('تعديل البريد','Edit email')}}</router-link>
          </template>
          <router-link v-else-if="missing || form.errors.token" href="/forgot-password" class="textlink">{{t('طلب رابط جديد','Request a new link')}}</router-link>
          <router-link v-if="!verify" href="/login" class="textlink">{{t('العودة لتسجيل الدخول','Back to sign in')}}</router-link>
        </div>
      </div>
    </section>
    <aside aria-hidden="true">
      <img :src="'/care/care.webp'" alt="">
      <div class="caption">
        <svg viewBox="0 0 420 90" fill="none"><path pathLength="1" d="M2 60H120Q135 60 146 39L154 25L172 76L198 4L218 72L231 50Q236 41 244 53Q249 60 263 60H418" stroke="currentColor" stroke-width="3" stroke-linejoin="round"/></svg>
        <h2>{{t('حسابك،','Your account,')}}<br><span>{{t('خطوتك للرعاية.','your care.')}}</span></h2>
      </div>
    </aside>
  </main>
</template>
<style scoped src="../../css/account.css"></style>
<style scoped>
.security .fields .code {font-size:1.45rem;text-align:center;letter-spacing:.36em;font-variant-numeric:tabular-nums}
.security .other {gap:18px}
.security .content bdi {overflow-wrap:anywhere}
</style>
