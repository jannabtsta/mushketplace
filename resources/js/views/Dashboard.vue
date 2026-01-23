<script setup>
import Button from "primevue/button";
import { useRouter } from "vue-router";
import { ref, onMounted, onUnmounted, computed } from 'vue';
import Dialog from 'primevue/dialog';
import axios from 'axios';

// NEW: use public image instead (served from /public/images)
const mushketLogo = '/images/mushketplace-logo.png';

const router = useRouter();
const disclaimerVisible = ref(false);
const pendingRole = ref(null);

// NEW: Check if user is logged in
const isLoggedIn = computed(() => {
  return !!localStorage.getItem('token');
});

// NEW: Available stocks for public display
const publicStocks = ref([]);
const loadingStocks = ref(false);

// NEW: Load public stocks
const loadPublicStocks = async () => {
  if (isLoggedIn.value) return; // Don't load if user is logged in
  
  try {
    loadingStocks.value = true;
    const res = await axios.get('http://127.0.0.1:8000/api/public/stocks');
    publicStocks.value = res.data || [];
  } catch (err) {
    console.error('Failed to load public stocks', err);
  } finally {
    loadingStocks.value = false;
  }
};

// NEW: Handle add to cart for logged-out users
const handleAddToCart = (item) => {
  // Redirect to login page - existing users can log in, new users can click "Register"
  router.push({ name: 'login' });
};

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

// NEW: hide the app sidebar only while this view is mounted
onMounted(() => {
  document.body.classList.add('hide-sidebar-on-dashboard');
  loadPublicStocks();
});
onUnmounted(() => {
  document.body.classList.remove('hide-sidebar-on-dashboard');
});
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
  <div class="dashboard-wrapper">
    <!-- Hero Header -->
    <div class="hero-header text-center mb-16">
      <div class="hero-badge">🍄 Premium Marketplace</div>
      <h1 class="hero-title">Welcome to Mushketplace</h1>
      <p class="hero-subtitle">
        Your premier destination for fresh, locally-sourced oyster mushrooms
      </p>
      <div class="hero-decoration"></div>
    </div>

    <!-- NEW: Public Stocks Display (for logged-out users) -->
    <div v-if="!isLoggedIn" class="max-w-[1400px] mx-auto mb-20 px-4">
      <h2 class="section-title">Available Products</h2>
      
      <div v-if="loadingStocks" class="text-center py-8">
        <p class="text-gray-500">Loading products...</p>
      </div>
      
      <div v-else-if="publicStocks.length === 0" class="text-center py-8">
        <p class="text-gray-500">No products available at the moment.</p>
      </div>
      
      <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <div
          v-for="item in publicStocks"
          :key="item.item_id"
          class="product-card p-5 rounded-2xl border border-gray-100 shadow-sm bg-white hover:shadow-lg transition-all"
        >
          <div class="flex justify-center mb-3">
            <img
              v-if="item.variant_image_url"
              :src="item.variant_image_url"
              alt="Product Image"
              class="w-40 h-40 object-cover rounded-lg"
            />
            <div v-else class="w-40 h-40 bg-gray-100 rounded-lg flex items-center justify-center">
              <span class="text-4xl">🍄</span>
            </div>
          </div>
          
          <h3 class="text-xl font-semibold text-gray-800 mb-1">{{ item.item_name }}</h3>
          <p v-if="item.item_variant" class="text-sm text-gray-500 mb-2">{{ item.item_variant }}</p>
          
          <p class="text-lg font-bold text-orange-600 mb-1">
            ₱{{ Number(item.selling_price).toFixed(2) }}
            <span class="text-sm text-gray-500 font-normal">/ kg</span>
          </p>
          <p class="text-xs text-gray-500 mb-4">{{ Number(item.total_qty).toFixed(2) }}kg available</p>
          
          <button
            @click="handleAddToCart(item)"
            class="w-full py-2.5 rounded-xl text-white font-medium shadow transition-all bg-orange-500 hover:bg-orange-600"
          >
            Add to Cart
          </button>
        </div>
      </div>
      
      <!-- Register CTA -->
      <div class="text-center mt-8">
        <p class="text-gray-600 mb-4">Log in to start ordering, or create an account if you're new!</p>
        <Button 
          label="Log In" 
          class="px-8 py-3 text-lg"
          style="background: linear-gradient(135deg, #d2691e, #b85815); border: none;"
          @click="router.push({ name: 'login' })"
        />
      </div>
    </div>

    <!-- System Description Section -->
    <div class="system-description max-w-[1400px] mx-auto mb-20">
      <div class="description-grid">
        <div class="description-card">
          <div class="card-icon">🚀</div>
          <h3 class="card-title">Smart Ordering System</h3>
          <p class="card-text">
            Browse our fresh mushroom inventory, place orders with real-time availability, 
            and track your delivery from farm to doorstep.
          </p>
        </div>
        <div class="description-card">
          <div class="card-icon">📦</div>
          <h3 class="card-title">Efficient Logistics</h3>
          <p class="card-text">
            Our integrated delivery system connects consumers, administrators, and riders 
            for seamless order fulfillment and tracking.
          </p>
        </div>
        <div class="description-card">
          <div class="card-icon">🌱</div>
          <h3 class="card-title">Quality Assurance</h3>
          <p class="card-text">
            Every mushroom is carefully monitored through our admin dashboard, ensuring 
            only the freshest products reach your table.
          </p>
        </div>
      </div>
    </div>

    <!-- Role Cards -->
    <div class="roles-section max-w-[1400px] mx-auto mb-20">
      <h2 class="section-title">Choose Your Portal</h2>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
        <!-- Consumers -->
        <div class="role-card consumer-card">
          <div class="card-header">
            <div class="role-icon">🛒</div>
            <h2 class="role-title">For Consumers</h2>
          </div>
          <p class="role-description">
            Browse and order fresh oyster mushrooms delivered to your door
          </p>
          <ul class="role-features">
            <li>✓ Real-time inventory</li>
            <li>✓ Easy ordering</li>
            <li>✓ Order status tracking</li>
          </ul>
          <Button 
            label="Start Shopping" 
            class="role-button consumer-button"
            @click="redirectToLogin('Consumer')" 
          />
          <div class="card-glow consumer-glow"></div>
        </div>

        <!-- Admin -->
        <div class="role-card admin-card">
          <div class="card-header">
            <div class="role-icon">⚙️</div>
            <h2 class="role-title">For Administrators</h2>
          </div>
          <p class="role-description">
            Manage inventory, orders, and delivery assignments
          </p>
          <ul class="role-features">
            <li>✓ Inventory management</li>
            <li>✓ Order oversight</li>
            <li>✓ Analytics dashboard</li>
          </ul>
          <Button 
            label="Admin Access" 
            class="role-button admin-button"
            @click="redirectToLogin('Administrator')" 
          />
          <div class="card-glow admin-glow"></div>
        </div>

        <!-- Riders -->
        <div class="role-card rider-card">
          <div class="card-header">
            <div class="role-icon">🏍️</div>
            <h2 class="role-title">For Riders</h2>
          </div>
          <p class="role-description">
            Manage deliveries and update order status
          </p>
          <ul class="role-features">
            <li>✓ Delivery assignments</li>
            <li>✓ Status updates</li>
          </ul>
          <Button 
            label="Rider Login" 
            class="role-button rider-button"
            @click="redirectToLogin('Rider')" 
          />
          <div class="card-glow rider-glow"></div>
        </div>
      </div>
    </div>

    <!-- About Us Section -->
    <div class="about-section max-w-[1500px] mx-auto">
      <div class="about-shell">
        <div class="about-glass">
          <div class="flex flex-col md:flex-row items-start gap-14">
            <div class="logo-frame modern-logo-frame">
              <!-- CHANGED: swapped to new logo -->
              <img
                :src="mushketLogo"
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
.dashboard-wrapper {
  padding: 2rem 1.5rem;
  min-height: 100vh;
  background: linear-gradient(180deg, #faf8f5 0%, #fff 100%);
}

/* Hero Section */
.hero-header {
  position: relative;
  padding: 3rem 1rem 2rem;
}
.hero-badge {
  display: inline-block;
  background: linear-gradient(135deg, #d2691e, #b85815);
  color: #fff;
  padding: .5rem 1.2rem;
  border-radius: 999px;
  font-size: .85rem;
  font-weight: 600;
  margin-bottom: 1.5rem;
  box-shadow: 0 4px 12px rgba(210,105,30,.3);
  animation: float 3s ease-in-out infinite;
}
@keyframes float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-8px); }
}
.hero-title {
  font-family: 'Calistoga', serif;
  font-size: 3.5rem;
  font-weight: 800;
  background: linear-gradient(135deg, #7b3f00, #d2691e, #b85815);
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
  margin-bottom: .75rem;
  line-height: 1.1;
}
.hero-subtitle {
  font-size: 1.25rem;
  color: #6b5a4a;
  font-weight: 500;
  max-width: 700px;
  margin: 0 auto 2rem;
}
.hero-decoration {
  width: 80px;
  height: 4px;
  background: linear-gradient(90deg, transparent, #d2691e, transparent);
  margin: 0 auto;
  border-radius: 2px;
}

/* System Description */
.system-description {
  padding: 0 1rem;
}
.description-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 2rem;
}
.description-card {
  background: linear-gradient(135deg, #fff 0%, #faf8f5 100%);
  padding: 2.5rem 2rem;
  border-radius: 1.5rem;
  border: 2px solid rgba(210,105,30,.15);
  transition: all .4s cubic-bezier(.25,.8,.25,1);
  position: relative;
  overflow: hidden;
}
.description-card::before {
  content: "";
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 5px;
  background: linear-gradient(90deg, #d2691e, #b85815);
  transform: scaleX(0);
  transition: transform .4s;
}
.description-card:hover {
  transform: translateY(-8px);
  box-shadow: 0 20px 40px -10px rgba(210,105,30,.25);
  border-color: rgba(210,105,30,.35);
}
.description-card:hover::before {
  transform: scaleX(1);
}
.card-icon {
  font-size: 3rem;
  margin-bottom: 1.2rem;
  display: inline-block;
  animation: bounce 2s infinite;
}
@keyframes bounce {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-10px); }
}
.card-title {
  font-size: 1.4rem;
  font-weight: 700;
  color: #7b3f00;
  margin-bottom: 1rem;
}
.card-text {
  color: #6b5a4a;
  line-height: 1.7;
  font-size: .95rem;
}

/* Roles Section */
.roles-section {
  padding: 0 1rem;
}
.section-title {
  font-family: 'Calistoga', serif;
  font-size: 2.5rem;
  text-align: center;
  color: #7b3f00;
  margin-bottom: 3rem;
  position: relative;
}
.section-title::after {
  content: "";
  position: absolute;
  bottom: -12px;
  left: 50%;
  transform: translateX(-50%);
  width: 100px;
  height: 4px;
  background: linear-gradient(90deg, #d2691e, #b85815);
  border-radius: 2px;
}
.role-card {
  background: #fff;
  border-radius: 2rem;
  padding: 2.5rem 2rem 2rem;
  position: relative;
  overflow: hidden;
  transition: all .4s cubic-bezier(.25,.8,.25,1);
  border: 2px solid transparent;
  box-shadow: 0 10px 30px -5px rgba(0,0,0,.08);
}
.role-card:hover {
  transform: translateY(-12px);
  box-shadow: 0 25px 50px -10px rgba(0,0,0,.15);
}
.consumer-card:hover { border-color: #22c55e; }
.admin-card:hover { border-color: #3b82f6; }
.rider-card:hover { border-color: #f59e0b; }
.card-header {
  margin-bottom: 1.5rem;
}
.role-icon {
  font-size: 3.5rem;
  margin-bottom: 1rem;
  display: inline-block;
  filter: drop-shadow(0 4px 8px rgba(0,0,0,.1));
}
.role-title {
  font-size: 1.5rem;
  font-weight: 700;
  color: #2d2d2d;
  margin-bottom: .5rem;
}
.role-description {
  color: #666;
  line-height: 1.6;
  margin-bottom: 1.5rem;
  font-size: .95rem;
}
.role-features {
  list-style: none;
  padding: 0;
  margin-bottom: 2rem;
  display: flex;
  flex-direction: column;
  gap: .5rem;
}
.role-features li {
  color: #555;
  font-size: .9rem;
  padding-left: 0;
}
.role-button {
  width: 100%;
  padding: .9rem;
  font-weight: 600;
  border-radius: .75rem;
  transition: all .3s;
  border: none;
  font-size: 1rem;
}
.consumer-button {
  background: linear-gradient(135deg, #22c55e, #16a34a) !important;
}
.consumer-button:hover {
  background: linear-gradient(135deg, #16a34a, #15803d) !important;
  transform: scale(1.02);
}
.admin-button {
  background: linear-gradient(135deg, #3b82f6, #2563eb) !important;
}
.admin-button:hover {
  background: linear-gradient(135deg, #2563eb, #1d4ed8) !important;
  transform: scale(1.02);
}
.rider-button {
  background: linear-gradient(135deg, #f59e0b, #d97706) !important;
}
.rider-button:hover {
  background: linear-gradient(135deg, #d97706, #b45309) !important;
  transform: scale(1.02);
}
.card-glow {
  position: absolute;
  width: 300px;
  height: 300px;
  border-radius: 50%;
  filter: blur(80px);
  opacity: 0;
  transition: opacity .4s;
  pointer-events: none;
}
.role-card:hover .card-glow {
  opacity: .15;
}
.consumer-glow {
  background: #22c55e;
  bottom: -150px;
  right: -150px;
}
.admin-glow {
  background: #3b82f6;
  bottom: -150px;
  right: -150px;
}
.rider-glow {
  background: #f59e0b;
  bottom: -150px;
  right: -150px;
}

/* About Us Section */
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
  .hero-title { font-size: 2.5rem; }
  .hero-subtitle { font-size: 1rem; }
  .section-title { font-size: 2rem; }
  .description-grid { gap: 1.5rem; }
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

/* NEW: hide common sidebar selectors when on Dashboard and allow main content to use full width */
.hide-sidebar-on-dashboard .layout-sidebar,
.hide-sidebar-on-dashboard .app-sidebar,
.hide-sidebar-on-dashboard #sidebar,
.hide-sidebar-on-dashboard .sidebar,
.hide-sidebar-on-dashboard .menu-sidebar {
  display: none !important;
}

/* NEW: Hide refund notification toast when on the public dashboard */
.hide-sidebar-on-dashboard .p-toast.p-toast-top-right {
    display: none !important;
}

/* allow main area to expand — common main selectors */
.hide-sidebar-on-dashboard .layout-main,
.hide-sidebar-on-dashboard .app-main,
.hide-sidebar-on-dashboard .main,
.hide-sidebar-on-dashboard .content {
  margin-left: 0 !important;
  width: 100% !important;
}

/* small safety: prevent overflow when sidebar removed */
.hide-sidebar-on-dashboard body,
.hide-sidebar-on-dashboard .layout {
  overflow-x: hidden;
}
</style>
