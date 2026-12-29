<script setup lang="ts">
import { arabic, t, message, specialties } from '../../utils/site'
import { paused, toggleMotion } from '../../utils/motion'
const page = usePage()
const user = page.props.user
const photo = computed(() => page.props.user.doctor?.profile_photo_url ?? null)
const locked = computed(()=>usePage().props.credentials_locked)
const security = useForm({current_password:'',password:'',password_confirmation:''})
function changePassword(){
  security.put('/profile/password',{preserveScroll:true,onFinish:()=>security.reset()})
}
const form = useForm({
  current_password:'',
  name:user.name, email:user.email, gender:user.gender,
  speciality:user.doctor?.speciality || '', qualification:user.doctor?.qualification || '',
  medical_history:user.patient?.medical_history || '', allergies:user.patient?.allergies || '',
  current_medications:user.patient?.current_medications || '',
})
</script>
<template>
  <main class="wrap workspace profile">
    <div :class="{'section-heading':user.role==='patient'}">
    <h1>{{t('ملفي الشخصي','My profile')}}</h1>
    <router-link v-if="user.role==='patient'" href="/records" class="textlink">{{t('ملفي الطبي والوصفات','Health record and prescriptions')}}</router-link>
    <p v-if="locked">{{t('لتغيير الاسم أو التخصص أو المؤهلات بعد إرسال المستندات، تواصل مع الإدارة.','Contact the administration to change your name, specialty or qualifications after submission.')}}</p>
    </div>
    <p v-if="!page.props.user.email_verified_at" class="verify-notice">
      <router-link class="textlink" href="/verify-email">{{t('تأكيد عنوان بريدي الإلكتروني','Verify my email address')}}</router-link>
    </p>
    <doctor-photo-settings v-if="user.role==='doctor' && user.doctor" :photo="photo" :specialty="user.doctor.speciality"/>
    <form class="fields profile-fields" @submit.prevent="form.post('/profile',{onFinish:()=>form.reset('current_password')})">
      <div class="account-data">
      <h2 v-if="user.role==='patient'">{{t('بيانات الحساب','Account details')}}</h2>
      <label>{{t('الاسم','Name')}}<input v-model="form.name" :disabled="locked" required></label>
      <label>{{t('البريد الإلكتروني','Email address')}}<input dir="ltr" type="email" v-model="form.email" required></label>
      <label v-if="form.email!==page.props.user.email">{{t('أدخل كلمة المرور الحالية لتغيير بريدك','Current password to change your email')}}<input dir="ltr" v-model="form.current_password" type="password" autocomplete="current-password" required></label>
      <label>{{t('الجنس','Gender')}}<select v-model="form.gender"><option value="male">{{t('ذكر','Male')}}</option><option value="female">{{t('أنثى','Female')}}</option></select></label>
      <template v-if="user.role==='doctor'">
        <label>{{t('التخصص','Specialty')}}<select v-model="form.speciality" :disabled="locked" required>
          <option v-if="!specialties.some(([key])=>key===user.doctor?.speciality)" :value="user.doctor?.speciality">{{user.doctor?.speciality}}</option>
          <option v-for="[key,ar,en] in specialties" :value="key" :key="key">{{t(ar,en)}}</option>
        </select></label>
        <label>{{t('المؤهلات','Qualifications')}}<textarea v-model="form.qualification" :disabled="locked" required/></label>
      </template>
      </div>
      <section v-if="user.role==='patient'" class="medical-data">
        <h2>{{t('البيانات الصحية','Health details')}}</h2>
        <label>{{t('التاريخ الطبي','Medical history')}}<textarea v-model="form.medical_history"/></label>
        <label>{{t('الحساسية','Allergies')}}<textarea v-model="form.allergies"/></label>
        <label>{{t('الأدوية الحالية','Current medications')}}<textarea v-model="form.current_medications"/></label>
      </section>
      <p role="alert" v-if="form.hasErrors">{{ message(form.errors) }}</p>
      <p role="status" v-if="form.recentlySuccessful">{{t('تم حفظ التغييرات.','Changes saved.')}}</p>
      <div class="save-profile">
        <button class="btn" :disabled="form.processing">{{form.processing?t('جارٍ الحفظ…','Saving…'):t('حفظ التغييرات','Save changes')}}</button>
        <button v-if="form.isDirty" type="button" class="textlink" :disabled="form.processing" @click="form.reset();form.clearErrors()">{{t('تراجع عن التغييرات','Discard changes')}}</button>
      </div>
    </form>
    <section class="settings-security">
      <h2>{{t('تغيير كلمة المرور','Change password')}}</h2>
      <form class="fields" @submit.prevent="changePassword">
        <label>{{t('كلمة المرور الحالية','Current password')}}<input type="password" dir="ltr" required autocomplete="current-password" v-model="security.current_password"></label>
        <label>{{t('كلمة المرور الجديدة','New password')}}<input type="password" required dir="ltr" minlength="8" maxlength="72" autocomplete="new-password" v-model="security.password"></label>
        <label>{{t('تأكيد كلمة المرور','Confirm password')}}<input type="password" dir="ltr" required minlength="8" maxlength="72" autocomplete="new-password" v-model="security.password_confirmation"></label>
        <p role="alert" v-if="security.hasErrors">{{security.errors.current_password?t('كلمة المرور الحالية غير صحيحة.','Incorrect current password.'):t('اختر كلمة مرور مختلفة من 8 أحرف على الأقل وأكّدها.','Use a different password of at least 8 characters and confirm it.')}}</p>
        <p role="status" v-if="security.recentlySuccessful">{{t('تم تغيير كلمة المرور.','Password changed.')}}</p>
        <button class="btn" :disabled="security.processing">{{t('تحديث كلمة المرور','Update password')}}</button>
      </form>
    </section>
    <section class="preferences" v-if="user.role==='patient'">
      <h2>{{t('تفضيلات العرض','Display preferences')}}</h2>
      <div><span>{{t('اللغة','Language')}}</span><button class="textlink" @click="arabic=!arabic">{{t('English','العربية')}}</button></div>
      <div><span>{{t('الحركة','Motion')}}</span><button class="textlink" @click="toggleMotion">{{paused?t('تشغيل الحركة','Enable motion'):t('إيقاف الحركة','Pause motion')}}</button></div>
    </section>
  </main>
</template>

<style scoped>
.settings-security{border-top:1px solid var(--line);margin-block:32px;padding-block:28px}
.settings-security .fields{max-width:560px;gap:16px;margin-top:20px;grid-template-columns:minmax(0,1fr)}
.verify-notice{margin-block:18px}
.account-data,.medical-data{display:grid;gap:18px;align-content:start;min-width:0}
</style>
