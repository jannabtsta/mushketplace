<script setup>
import Button from "primevue/button";
import { useRouter } from "vue-router";
import { ref } from 'vue';
import Dialog from 'primevue/dialog';

const router = useRouter();
const disclaimerVisible = ref(false);
const pendingRole = ref(null);

// Redirect function
const redirectToLogin = (role) => {
  pendingRole.value = role;
  disclaimerVisible.value = true;
};
const proceedLogin = () => {
  if (pendingRole.value) {
    router.push({ name: 'login', state: { role: pendingRole.value } });
  }
  disclaimerVisible.value = false;
  pendingRole.value = null;
};
const cancelDisclaimer = () => {
  disclaimerVisible.value = false;
  pendingRole.value = null;
};
</script>

<template>
  <!-- Disclaimer Dialog -->
  <Dialog 
    v-model:visible="disclaimerVisible" 
    modal 
    header="Delivery Service Area" 
    :closable="false"
  >
    <p class="mb-3 text-sm">
      We currently deliver only to the following areas:
    </p>
    <ul class="list-disc ml-5 text-sm mb-4">
      <li><strong>Laguna:</strong> San Pedro, Biñan, Santa Rosa, Cabuyao, Calamba</li>
      <li><strong>Batangas:</strong> Sto. Tomas, Balete, Mataas na Kahoy, Lipa</li>
    </ul>
    <p class="text-xs mb-4">If you are outside these locations, delivery is not yet available.</p>
    <div class="flex gap-2 justify-end">
      <Button label="Cancel" severity="secondary" @click="cancelDisclaimer" />
      <Button label="Proceed to Login" class="bg-orange-600 border-none" @click="proceedLogin" />
    </div>
  </Dialog>

  <!-- Existing content -->
  <div class="p-6">
    <!-- Header -->
    <div class="text-center mb-10">
      <h1 class="text-4xl font-bold text-brown-700">Welcome to Mushketplace</h1>
      <p class="text-lg text-gray-600">
        Your premier destination for fresh, locally-sourced oyster mushrooms
      </p>
    </div>

    <!-- Role Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-12">
      <!-- Consumers -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Consumers</h2>
        <p class="mb-4 text-gray-600">
          Browse and order fresh oyster mushrooms delivered to your door
        </p>
        <Button 
          label="Start Shopping" 
          class="w-full bg-orange-600 border-none"
          @click="redirectToLogin('Consumer')" 
        />
      </div>

      <!-- Admin -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Administrators</h2>
        <p class="mb-4 text-gray-600">
          Manage inventory, orders, and delivery assignments
        </p>
        <Button 
          label="Admin Access" 
          class="w-full bg-orange-600 border-none"
          @click="redirectToLogin('Administrator')" 
        />
      </div>

      <!-- Riders -->
      <div class="p-6 bg-white shadow rounded-xl text-center">
        <h2 class="text-xl font-semibold mb-2">For Riders</h2>
        <p class="mb-4 text-gray-600">
          Manage deliveries and update order status
        </p>
        <Button 
          label="Rider Login" 
          class="w-full bg-orange-600 border-none"
          @click="redirectToLogin('Rider')" 
        />
      </div>
    </div>

    <!-- About Us Section -->
    <div class="about-section max-w-[1500px] mx-auto">
      <div class="about-shell">
        <div class="about-glass">
          <div class="flex flex-col md:flex-row items-start gap-14">
            <div class="logo-frame modern-logo-frame">
              <img
                src="/images/mushketplace-logo.png"
                alt="Mushketplace Logo"
                class="about-logo ultra-wide h-auto object-contain"
              />
            </div>
            <div class="about-text">
              <h3 class="about-title gradient-text relative">
                THE GOODMUSHROOM FARM
                <span class="accent-bar"></span>
              </h3>
              <p class="tagline tracking-wide font-medium mb-6">
                Cultivating Quality & Innovation in Oyster Mushroom Farming
              </p>
              <div class="flex flex-wrap gap-3 mb-8">
                <span class="chip chip-lg chip-neo">Fresh</span>
                <span class="chip chip-lg chip-neo">Sterile-Grown</span>
                <span class="chip chip-lg chip-neo">Sustainable</span>
              </div>
              <p class="lead mb-5">
                Our mushrooms are grown in a greenhouse under sterile conditions to maintain its quality.
              </p>
              <p class="lead">
                TGMF is in the business of Oyster Mushroom farming, selling fresh harvests and by-products and training.
                Our love for what we do instills a sense of purpose and meaning in our efforts. It gives us the drive to
                continually improve, innovate, and excel.
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.text-brown-700 {
  color: #7b3f00; /* Mushroom-brown color */
}
.bg-orange-600 {
  background-color: #d2691e !important; /* Dark orange */
}
.about-section {
  margin-top: 3.5rem;
  padding: 0 2rem 4rem;
}
.about-shell {
  position: relative;
  border-radius: 2rem;
  padding: 2px; /* gradient border thickness */
  background: linear-gradient(140deg,#d2691e 0%,#e6c7a7 40%,#fff 70%,#b85815 100%);
  box-shadow: 0 12px 40px -10px rgba(0,0,0,.18);
}
.about-glass {
  background: rgba(255,255,255,.7);
  backdrop-filter: blur(12px) saturate(140%);
  border-radius: 1.9rem;
  padding: 3.2rem 3rem 3.4rem;
  position: relative;
  overflow: hidden;
}
.about-glass::before {
  content:"";
  position:absolute;
  inset:0;
  background:
    radial-gradient(circle at 15% 25%, rgba(210,105,30,.08) 0%, transparent 60%),
    radial-gradient(circle at 85% 70%, rgba(123,63,0,.08) 0%, transparent 55%);
  pointer-events:none;
  mix-blend-mode: multiply;
}
.about-title {
  font-family: 'Calistoga', serif;
  font-size: 2.6rem;
  font-weight: 800;
  line-height: 1.1;
  letter-spacing: .5px;
  margin-bottom: 1.4rem;
}
.gradient-text {
  background: linear-gradient(90deg,#b85815,#d2691e,#7b3f00);
  -webkit-background-clip: text;
  color: transparent;
}
.tagline {
  font-size: .95rem;
  color: #7b3f00;
  position: relative;
}
.tagline::before {
  content:"";
  position:absolute;
  left:0;
  top:-0.6rem;
  width:70px;
  height:3px;
  background: var(--gm-gradient);
  border-radius: 2px;
  opacity:.5;
}
.lead {
  font-size: 1.08rem;
  line-height: 1.75;
  font-weight: 500;
  color: #433728;
}
.logo-frame {
  padding: 1.8rem 2.2rem;
  border-radius: 1.5rem;
  background: radial-gradient(circle at 30% 35%, #fff 0%, #f4e9df 68%);
  box-shadow: 0 8px 30px -10px rgba(0,0,0,.25);
  position: relative;
}
.modern-logo-frame::after {
  content:"";
  position:absolute;
  inset:0;
  border: 1.5px solid rgba(210,105,30,.35);
  border-radius: 1.5rem;
  pointer-events:none;
}
.about-logo {
  /* reduced from 50rem */
  width: clamp(14rem, 28vw, 32rem);
  max-width: 100%;
  transition: transform .5s cubic-bezier(.25,.8,.25,1), filter .5s;
  filter: drop-shadow(0 4px 8px rgba(0,0,0,.15));
}
.about-logo:hover {
  transform: scale(1.06) rotate(-1deg);
  filter: drop-shadow(0 6px 14px rgba(0,0,0,.25));
}
.accent-bar {
  position:absolute;
  left:0;
  bottom:-10px;
  width:110px;
  height:6px;
  background: var(--gm-gradient);
  border-radius:3px;
  animation: barPulse 4s ease-in-out infinite;
}
@keyframes barPulse {
  0%,100% { transform: scaleX(1); opacity:.85; }
  50% { transform: scaleX(.6); opacity:.55; }
}
.chip {
  background: var(--gm-gradient);
  color:#fff;
  font-size:.7rem;
  letter-spacing:.7px;
  padding:.6rem .95rem;
  border-radius:999px;
  text-transform:uppercase;
  font-weight:600;
  position:relative;
  overflow:hidden;
  display:inline-flex;
  align-items:center;
  gap:.4rem;
  box-shadow:0 4px 12px -4px rgba(0,0,0,.25);
}
.chip-neo {
  background: linear-gradient(135deg,#fff 0%,#f6e9de 40%,#e8d3c1 70%);
  color:#7b3f00;
  border:1px solid rgba(210,105,30,.35);
}
.chip-neo::before {
  content:"";
  position:absolute;
  inset:0;
  background: linear-gradient(135deg,rgba(210,105,30,.12),transparent 55%);
  mix-blend-mode: multiply;
}
.chip-neo:hover {
  background: linear-gradient(135deg,#ffddc2 0%,#fff 100%);
}
.ultra-wide { /* ensures large but responsive image */
  max-width: clamp(14rem, 28vw, 32rem);
}
@media (max-width: 768px) {
  .about-glass { padding: 2.4rem 1.75rem 2.8rem; }
  .about-title { font-size: 2.15rem; }
  .lead { font-size: 1rem; }
  .logo-frame { margin-bottom: 1.5rem; }
}
@media (min-width: 1200px) {
  .about-title { font-size: 2.9rem; }
  .lead { font-size: 1.15rem; }
}
/* (Optional) explicit width if needed */
@media (min-width: 1280px) {
  .about-section { max-width: 1500px; }
}
</style>

<style>
/* Global font import (not scoped) */
@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Calistoga&display=swap');
</style>
