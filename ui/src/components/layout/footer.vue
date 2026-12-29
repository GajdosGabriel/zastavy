<script setup>
import { ref } from 'vue';
import { NAV_ITEMS } from '../../constants';
import { storeToRefs } from 'pinia';
import { useUsers as useUser } from '../../store/StoreUsers';
import videoThumbnail from '../../assets/footer-video.jpg';

const { getUser } = storeToRefs(useUser());
const playVideo = ref(false);
</script>

<!-- <template>
  <div class="bg-slate-700 text-slate-100 p-5 ">FOOTER</div>
</template> -->


<template>
  <div class="w-full bg-gray-800 text-gray-300 pt-2">
    <div class="md:flex justify-between max-w-7xl mx-auto">
      <div class="m-4 w-auto md:w-[356px] md:shrink-0">
        <h3 class="font-semibold text-lg">Video o nás</h3>
        <!-- Prehrávač sa načíta až po kliknutí, inak Vimeo spomaľuje každú stránku. -->
        <iframe v-if="playVideo" src="https://player.vimeo.com/video/62613770?autoplay=1&amp;dnt=1" width="100%" height="200"
          class="block rounded-sm" frameborder="0" allow="autoplay; fullscreen" allowfullscreen title="Video o firme"></iframe>
        <button v-else type="button" @click="playVideo = true"
          class="group relative flex h-[200px] w-full items-center justify-center overflow-hidden rounded-sm bg-gray-900 text-white focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
          aria-label="Prehrať video">
          <img :src="videoThumbnail" width="640" height="360" loading="lazy" alt=""
            class="absolute inset-0 h-full w-full object-cover" />
          <span class="relative flex items-center rounded-sm bg-black/70 px-4 py-2 group-hover:bg-black/90">
            <svg viewBox="0 0 24 24" class="mr-2 h-10 w-10" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z" /></svg>
            Prehrať video
          </span>
        </button>
      </div>

      <div class="m-4">
        <h3 class="font-semibold text-lg border-b-2 border-gray-500 mb-2">
          Prevádzka a kontakt
        </h3>
        <address class="not-italic text-sm leading-6">
          <ul>
            <li class="font-semibold text-gray-100">Gajdoš Gabriel – Reprezent</li>
            <li>Prevádzka: Slatinská 14, 821 07 Bratislava</li>
            <li>Sídlo: Sekčovská 19, 086 41 Raslavice</li>
            <li>IČO: 14 287 315 · DIČ: 1020747398</li>
            <li>IČ DPH: SK1020747398</li>
            <li>
              Telefón:
              <a class="inline-block py-0.5 hover:underline" href="tel:+421905320616">0905 320 616</a>
            </li>
            <li>
              E-mail:
              <a class="mail inline-block py-0.5 hover:underline" href="mailto:obchod@zastavy-vlajky.sk">obchod@zastavy-vlajky.sk</a>
            </li>
          </ul>
        </address>
      </div>
      <div class="m-4">
        <h3 class="font-semibold text-lg border-b-2 border-gray-500 mb-2">
          Linky
        </h3>
        
        <ul class="footer_list">
          <li v-for="item in NAV_ITEMS" :key="item.NAME">
            <router-link :to="{ name: item.ROUTE }" class="inline-block py-1.5">
              {{ item.NAME }}
            </router-link>
          </li>

          <li v-if="!getUser?.isAuth">
            <router-link :to="{ name: 'public.login.index' }" class="inline-block py-1.5">
              Prihlásiť sa
            </router-link>
          </li>
        </ul>
      </div>
      <div class="clearfix"></div>
    </div>

    <div class="text-center border-t border-gray-700 p-3 text-sm text-gray-300">
      <p>&copy; {{ new Date().getFullYear() }} Gajdoš Gabriel – Reprezent · Všetky práva vyhradené</p>
    </div>
  </div>
</template>

<script>
// import useUser from "../../store/Users";

// export default {

//   setup() {

//     const { getUser } = useUser();

//     return {
//       getUser
//     }

//   }
// }
</script>
