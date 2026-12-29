<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3'
import { ArrowLeft, ArrowRight, Check, Eye, EyeOff, Globe2, LockKeyhole, Mail } from '@lucide/vue'
import { arabic, t } from '../../utils/site'

const props = defineProps<{ mode: 'verify' | 'forgot' | 'code' | 'new' | 'reset', address?: string, retryAfter?: number }>()
const page = usePage()
const params = new URLSearchParams(location.hash.slice(1))
const invite = params.get('invite') === '1'
const form = useForm({ email: props.address || '', code: '', password: '', password_confirmation: '' })
const status = computed(() => page.props.account_status)
const verify = computed(() => props.mode === 'verify')
const coding = computed(() => verify.value || props.mode === 'code')
const choosing = computed(() => props.mode === 'new' || props.mode === 'reset')
const invalidLink = computed(() => props.mode === 'reset' && (!params.get('email') || !params.get('token') || form.errors.token))
const current = computed(() => ['forgot', 'code', 'new'].indexOf(props.mode))
const title = computed(() => {
  if (verify.value) return t('تأكيد بريدك الإلكتروني', 'Verify your email')
  if (invalidLink.value) return t('الرابط غير صالح', 'Link unavailable')
  if (props.mode === 'reset' && invite) return t('تفعيل حساب الفريق', 'Activate your team account')
  if (choosing.value) return t('كلمة مرور جديدة', 'New password')
  return coding.value ? t('أدخل رمز الاستعادة', 'Enter your code') : t('نسيت كلمة المرور؟', 'Forgot your password?')
})
const fields = ['password', 'password_confirmation'] as const
const shown = reactive({ password: false, password_confirmation: false })
const heading = ref<HTMLElement>()
const codeInput = ref<HTMLInputElement>()
const remaining = ref(0)
let timer: ReturnType<typeof setInterval>
function countdown(seconds: number) {
  clearInterval(timer)
  remaining.value = seconds
  if (seconds <= 0) return
  const until = Date.now() + seconds * 1000
  timer = setInterval(() => {
    remaining.value = Math.max(0, Math.ceil((until - Date.now()) / 1000))
    if (!remaining.value) clearInterval(timer)
  }, 1000)
}
function refreshLink() {
  if (props.mode === 'reset' && location.hash.includes('token=')) location.reload()
}
onMounted(() => {
  window.addEventListener('hashchange', refreshLink)
  countdown(props.retryAfter ?? (verify.value && status.value === 'sent' ? 60 : 0))
})
onUnmounted(() => {
  window.removeEventListener('hashchange', refreshLink)
  clearInterval(timer)
})
watch(() => props.mode, async () => {
  form.reset('code', 'password', 'password_confirmation')
  form.clearErrors()
  shown.password = shown.password_confirmation = false
  countdown(props.retryAfter || 0)
  await nextTick()
  heading.value?.focus({ preventScroll: true })
})
function inputCode(event: Event) {
  const input = event.target as HTMLInputElement
  input.value = input.value.replace(/[٠-٩۰-۹]/g, d => String(d.charCodeAt(0) & 15)).replace(/\D/g, '').slice(0, 6)
  form.code = input.value
  form.clearErrors('code')
}
function submit(resend = false) {
  if (form.processing || (resend && remaining.value)) return
  if (choosing.value && form.password !== form.password_confirmation) {
    form.setError('password_confirmation', 'mismatch')
    document.getElementById('password_confirmation')?.focus()
    return
  }

  const endpoint = choosing.value ? '/reset-password'
    : verify.value ? (resend ? '/verify-email/resend' : '/verify-email')
    : coding.value && !resend ? '/forgot-password/code' : '/forgot-password'
  form.transform(data => {
    if (choosing.value) return {
      password: data.password, password_confirmation: data.password_confirmation,
      ...(props.mode === 'reset' ? { email: params.get('email'), token: params.get('token') } : {}),
    }
    if (verify.value && resend) return {}
    if (coding.value && !resend) return { code: data.code }
    return { email: props.address || data.email }
  }).post(endpoint, {
    replace: props.mode !== 'forgot',
    onError() {
      form.reset('code')
      nextTick(() => document.querySelector<HTMLInputElement>('.security input[aria-invalid=true]')?.focus())
    },
    onSuccess() {
      if (resend) {
        form.reset('code')
        countdown(props.retryAfter ?? 60)
        codeInput.value?.focus()
      }
    },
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
        <ol v-if="current >= 0" class="steps" :aria-label="t('خطوات استعادة الحساب','Account recovery steps')">
          <li v-for="(label,i) in [t('البريد','Email'), t('الرمز','Code'), t('كلمة المرور','Password')]" :key="i"
              :class="{done:i<current}" :aria-current="i===current?'step':undefined">
            <span><Check v-if="i<current" :size="14"/><template v-else>{{i+1}}</template></span>{{label}}
          </li>
        </ol>
        <h1 id="security-title" tabindex="-1" ref="heading">{{title}}</h1>
        <p v-if="invalidLink" role="alert">{{t('انتهت صلاحية الرابط أو سبق استخدامه. يمكنك المتابعة برمز يصل إلى بريدك.','This link has expired or was used. You can continue with an email code.')}}</p>
        <p v-else-if="choosing">{{t('اختر كلمة مرور لا تقلّ عن 8 أحرف، ولا تستخدمها في حساب آخر.','Use at least 8 characters and a password you don’t use elsewhere.')}}</p>
        <template v-else-if="coding">
          <p>{{verify ? t('أدخل رمز التحقق المكوّن من 6 أرقام المرسل إلى','Enter the six-digit verification code sent to') : t('إذا كان لديك حساب، سيصلك رمز من 6 أرقام على','If you have an account, we’ll send a six-digit code to')}}</p>
          <div class="address"><bdi dir="ltr">{{verify ? page.props.auth.user.email : address}}</bdi>
            <router-link class="textlink" :href="verify?'/profile':'/forgot-password'" :preserve-state="!verify" replace>{{t('تعديل البريد','Edit email')}}</router-link>
          </div>
        </template>
        <template v-else>
          <p>{{t('أدخل بريدك المسجّل لنرسل لك رمزًا تختار به كلمة مرور جديدة.','Enter your account email to get a code and choose a new password.')}}</p>
          <p v-if="status==='expired'" role="alert">{{t('انتهت جلسة الاستعادة. اطلب رمزًا جديدًا للمتابعة.','Your recovery session ended. Request a new code to continue.')}}</p>
        </template>

        <form v-if="!invalidLink" :key="mode" class="fields" :aria-busy="form.processing" @submit.prevent="submit()">
          <template v-if="coding">
            <label for="security-code">{{t('رمز التحقق','Verification code')}}
              <input id="security-code" ref="codeInput" class="code" dir="ltr" autocomplete="one-time-code" inputmode="numeric"
                pattern="[0-9]{6}" placeholder="······" :value="form.code" @input="inputCode" required :aria-invalid="!!form.errors.code" aria-describedby="code-note">
            </label>
            <small id="code-note">{{t('الرمز صالح لمدة 10 دقائق. تحقّق من مجلد الرسائل غير المرغوب فيها أيضًا.','Your code expires in 10 minutes. Check your spam folder too.')}}</small>
          </template>
          <template v-else-if="choosing">
            <div v-for="field in fields" :key="field" class="password">
              <label :for="field">{{field==='password'?t('كلمة المرور الجديدة','New password'):t('تأكيد كلمة المرور','Confirm password')}}</label>
              <div class="field-icon"><LockKeyhole :size="19"/>
                <input :id="field" dir="ltr" v-model="form[field]" :type="shown[field]?'text':'password'" autocomplete="new-password"
                  minlength="8" maxlength="72" required :aria-invalid="!!form.errors[field]" @input="form.clearErrors('password','password_confirmation')">
                <button type="button" :aria-controls="field" :aria-label="shown[field]?t('إخفاء كلمة المرور','Hide password'):t('إظهار كلمة المرور','Show password')" @click="shown[field]=!shown[field]">
                  <EyeOff v-if="shown[field]" :size="19"/><Eye v-else :size="19"/>
                </button>
              </div>
            </div>
          </template>
          <label v-else>{{t('البريد الإلكتروني','Email address')}}
            <span class="field-icon"><Mail :size="19"/><input dir="ltr" v-model.trim="form.email" :aria-invalid="!!form.errors.email" type="email" placeholder="name@example.com" maxlength="255" autocomplete="email" required></span>
          </label>
          <p v-if="form.errors.delivery || status==='unavailable'" role="alert">{{t('خدمة البريد غير متاحة حاليًا. جرّب لاحقًا.','Email delivery is currently unavailable. Try again later.')}}</p>
          <p v-else-if="form.hasErrors" role="alert">{{coding?t('تحقّق من آخر رمز وصلك أو اطلب رمزًا جديدًا.','Check your latest code or request a new one.'):choosing?t('تأكّد من تطابق كلمتي المرور وطولهما.','Check the password length and confirmation.'):t('تحقّق من بريدك الإلكتروني.','Check your email address.')}}</p>
          <button class="btn" :disabled="form.processing">
            {{form.processing?t('لحظة من فضلك…','Please wait…'):verify?t('تأكيد البريد','Verify email'):choosing?t('حفظ كلمة المرور','Save password'):coding?t('تأكيد الرمز','Confirm code'):t('إرسال رمز الاستعادة','Send recovery code')}}<ArrowRight class="arrow" :size="18"/>
          </button>
        </form>
        <div class="other">
          <button v-if="coding" class="textlink" :disabled="remaining>0 || form.processing" @click="submit(true)">
            {{remaining?t('إعادة الإرسال بعد','Resend in'):t('إعادة إرسال الرمز','Resend code')}} <bdi v-if="remaining" dir="ltr">0:{{String(remaining).padStart(2,'0')}}</bdi>
          </button>
          <router-link v-if="invalidLink" href="/forgot-password" class="textlink">{{t('طلب رمز استعادة','Get a recovery code')}}</router-link>
          <router-link v-if="!verify" href="/login" class="back"><ArrowLeft class="arrow" :size="16"/>{{t('العودة لتسجيل الدخول','Back to sign in')}}</router-link>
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
.security .steps {margin:0 0 28px}
.security .steps .done span {color:var(--ink)}
.security .address {display:flex;align-items:center;flex-wrap:wrap;column-gap:16px;margin-top:6px}
.security .address bdi {color:var(--ink);font-weight:600;overflow-wrap:anywhere;min-width:0}
.security .address a {font-size:.93rem;padding-block:6px}
.security .fields .code {font:600 2rem/1.4 Europa,Arial,sans-serif;letter-spacing:.42em;text-indent:.42em;text-align:center;font-variant-numeric:tabular-nums;background:#f6f8ff}
.security .fields .code:focus {background:#fff}
.security .fields input[aria-invalid=true] {border-color:#b33348}
.security [role=alert] {color:#a11e3c}
.security .other {gap:10px 22px}
.security .other>* {min-height:42px}
.security .other button:disabled {color:var(--muted);cursor:default;opacity:1}
.security .other bdi {font-variant-numeric:tabular-nums}
@media(max-width:790px){
  .security .steps {margin-bottom:18px}
  .security .other {margin-top:16px;flex-direction:column;gap:0}
  .security h1 {font-size:clamp(28px,7vw,34px)}
  .security .fields {margin-top:18px}
  .security .fields .code {font-size:1.7rem}
}
</style>
