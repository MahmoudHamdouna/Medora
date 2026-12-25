<script setup lang="ts">
import { ArrowLeft, BadgeCheck, GraduationCap, MapPin } from '@lucide/vue'
import { specialty,t } from '../../utils/site'
import './directory.css'
const page=usePage()
const doctor=computed(()=>page.props.doctor)
const directory=computed(()=>'/doctors'+new URL(page.url,location.origin).search)
</script>
<template>
  <main class="directory wrap physician">
    <router-link :href="directory" class="textlink"><ArrowLeft class="arrow" :size="18"/>{{t('دليل الأطباء','All doctors')}}</router-link>
    <section class="banner">
      <doctor-symbol :specialty="doctor.speciality" :photo="doctor.profile_photo_url"/>
      <div>
        <p class="verified"><BadgeCheck :size="19"/>{{t('طبيب معتمد','Verified doctor')}}</p>
        <h1><bdi>{{doctor.user.name}}</bdi></h1>
        <p>{{specialty(doctor.speciality)}}</p>
      </div>
    </section>
    <div class="about">
      <section>
        <h2><GraduationCap/>{{t('المؤهلات','Qualifications')}}</h2>
        <p dir="auto">{{doctor.qualification||t('لم تُضف مؤهلات بعد.','No qualifications listed yet.')}}</p>
      </section>
      <section>
        <h2><MapPin/>{{t('العيادات','Clinics')}}</h2>
        <article v-for="clinic in doctor.bookable_clinics" :key="clinic.id">
          <div><h3><bdi>{{clinic.name}}</bdi></h3><p><bdi>{{[clinic.city,clinic.address].filter(Boolean).join(' · ')}}</bdi></p></div>
        </article>
        <p v-if="!doctor.bookable_clinics.length">{{doctor.practices_exists?t('لا توجد عيادة متاحة حاليًا.','No clinics available right now.'):t('يمكنك الحجز مباشرة مع الطبيب دون اختيار عيادة.','Book directly with this doctor without selecting a clinic.')}}</p>
      </section>
    </div>
  </main>
</template>
