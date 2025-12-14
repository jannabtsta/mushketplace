<script setup>
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import { useToast } from 'primevue/usetoast';
import { useRouter } from 'vue-router';
import Select from 'primevue/select';

const toast = useToast();
const router = useRouter();

const business_name = ref('');
const business_address = ref('');
const barangay = ref('');
const municipality = ref('');
const province = ref('');
const business_contact_no = ref('');
const loading = ref(false);

// Province/City/Barangay data (same as Registration.vue)
const PROVINCES = [
  { label: 'Laguna', value: 'Laguna' },
  { label: 'Batangas', value: 'Batangas' }
];
const CITIES_BY_PROVINCE = {
  Laguna: [
    { label: 'San Pedro', value: 'San Pedro' },
    { label: 'Binan', value: 'Binan' },
    { label: 'Sta Rosa', value: 'Sta Rosa' },
    { label: 'Cabuyao', value: 'Cabuyao' },
    { label: 'Calamba', value: 'Calamba' },
  ],
  Batangas: [
    { label: 'Sto Tomas', value: 'Sto Tomas' },
    { label: 'Balete', value: 'Balete' },
    { label: 'Mataas na kahoy', value: 'Mataas na kahoy' },
    { label: 'Lipa', value: 'Lipa' },
  ],
};
const BARANGAYS_BY_CITY = {
  'San Pedro': [
    'Bagong Silang','Calendola','Chrysanthemum','Cuyab','Estrella','Fatima','G.S.I.S.','Landayan','Langgam','Laram','Magsaysay','Maharlika','Narra','Nueva','Pacita I','Pacita II','Población','Riverside','Rosario','San Antonio','San Lorenzo','San Roque','San Vicente','Sampaguita Village','Santo Niño','United Bayanihan','United Better Living'
  ].map(b => ({ label: b, value: b })),
  'Binan': [
    'Biñan','Bungahan','Canlalay','Casile','De La Paz','Ganado','Langkiwa','Loma','Malaban','Malamig','Mampalasan','Platero','Poblacion','San Antonio','San Francisco (Halang)','San Jose','San Vicente','Santo Domingo','Santo Niño','Soro-soro','Santo Tomas','Timbao','Tubigan','Zapote'
  ].map(b => ({ label: b, value: b })),
  'Sta Rosa': [
    'Aplaya','Balibago','Caingin','Dila','Dita','Don Jose','Ibaba','Kanluran (Poblacion Uno)','Labas','Macabling','Malitlit','Malusak (Poblacion Dos)','Market Area (Poblacion Tres)','Pooc','Pulong Santa Cruz','Santo Domingo','Sinalhan','Tagapo'
  ].map(b => ({ label: b, value: b })),
  'Cabuyao': [
    'Baclaran','Banaybanay','Banlic','Bigaa','Butong','Casile','Diezmo','Gulod','Mamatid','Marinig','Niugan','Pittland','Pulo','Sala','San Isidro','Barangay Uno (Pob.)','Barangay Dos (Pob.)','Barangay Tres (Pob.)'
  ].map(b => ({ label: b, value: b })),
  'Calamba': [
    'Bagong Kalsada','Bañadero','Banlic','Barandal','Batino','Bubuyan','Bucal','Bunggo','Burol','Camaligan','Canlubang','Halang','Hornalan','La Mesa','Laguerta','Lawa','Lecheria','Looc','Majada Labas','Makiling','Mapagong','Masili','Mayapa','Milagrosa','Paciano Rizal','Palingon and Lingga, Aplaya','Palo-Alto','Pansol','Parian','Poblacion','Prinza','Punta','Sampiruhan','San Cristobal','Turbina','Ulango','Uwisan'
  ].map(b => ({ label: b, value: b })),
  'Sto Tomas': [
    'Poblacion I (Barangay I)','Poblacion II (Barangay II)','Poblacion III (Barangay III)','Poblacion IV (Barangay IV)',
    'San Agustin','San Antonio','San Bartolome','San Felix','San Fernando','San Francisco','San Isidro Norte','San Isidro Sur','San Joaquin','San Jose','San Juan','San Luis','San Miguel','San Pablo','San Pedro','San Rafael','San Roque','San Vicente',
    'Santa Ana','Santa Anastacia','Santa Clara','Santa Cruz','Santa Elena','Santa Maria','Santiago','Santa Teresita'
  ].map(b => ({ label: b, value: b })),
  'Balete': [
    'Alangilan','Calawit','Looc','Magapi','Makina','Malabanan','Paligawan','Palsara','Poblacion','Sala','Sampalocan','Solis','San Sebastian'
  ].map(b => ({ label: b, value: b })),
  'Mataas na kahoy': [
    'Barangay I (Pob.)','Barangay II (Pob.)','Barangay III (Pob.)','Barangay IV (Pob.)','Bayorbor','Bubuyan','Calingatan','Kinalaglagan'
  ].map(b => ({ label: b, value: b })),
  'Lipa': [
    'Adya','Anilao','Anilao-Labac','Antipolo del Norte','Antipolo del Sur','Bagong Pook','Balintawak','Banaybanay','Barangay 12','Bolbok','Bugtong na Pulo','Bulacnin','Bulaklakan','Calamias','Cumba','Dagatan','Duhatan','Halang','Inosloban','Kayumanggi','Latag','Lodlod','Lumbang','Mabini','Malagonlong','Malitlit','Marauoy','Mataas na Lupa','Munting Pulo','Pagolingin Bata','Pagolingin East','Pagolingin West','Pangao','Pinagkawitan','Pinagtongulan','Plaridel','Poblacion Barangay 1','Poblacion Barangay 10','Poblacion Barangay 11','Poblacion Barangay 2','Poblacion Barangay 3','Poblacion Barangay 4','Poblacion Barangay 5','Poblacion Barangay 6','Poblacion Barangay 7','Poblacion Barangay 8','Poblacion Barangay 9','Poblacion Barangay 9-A','Pusil','Quezon','Rizal','Sabang','Sampaguita','San Benito','San Carlos','San Celestino','San Francisco','San Guillermo','San Jose','San Lucas','San Salvador','San Sebastian','Santo Niño','Santo Toribio','Sapac','Sico','Talisay','Tambo','Tangob','Tanguay','Tibig','Tipacan'
  ].map(b => ({ label: b, value: b })),
};

// Computed options
const cityOptions = computed(() => CITIES_BY_PROVINCE[province.value] || []);
const barangayOptions = computed(() => BARANGAYS_BY_CITY[municipality.value] || []);

// Reset dependent fields
watch(province, () => {
  municipality.value = '';
  barangay.value = '';
});
watch(municipality, () => {
  barangay.value = '';
});

const createFarmer = async () => {
  try {
    loading.value = true;
    const token = localStorage.getItem('token');
    if (token) axios.defaults.headers.common['Authorization'] = `Bearer ${token}`;
    else delete axios.defaults.headers.common['Authorization'];

    const payload = {
      business_name: business_name.value,
      business_address: business_address.value,
      barangay: barangay.value,
      municipality: municipality.value,
      province: province.value,
      business_contact_no: business_contact_no.value,
    };

    const res = await axios.post('https://mushroom.on-forge.com/api/farmer-details', payload);
    toast.add({ severity: 'success', summary: 'Created', detail: 'Farmer detail created', life: 3000 });
    router.push('/admin/addstock');
  } catch (err) {
    console.error(err);
    toast.add({ severity: 'error', summary: 'Error', detail: 'Failed to create farmer detail', life: 3000 });
  } finally {
    loading.value = false;
  }
};
</script>

<template>
  <div class="p-6 max-w-2xl mx-auto bg-white rounded-2xl shadow-md mt-10">
    <h2 class="text-2xl font-bold text-gray-800 mb-6 text-center">Add Farmer Detail</h2>

    <div class="grid grid-cols-1 gap-4 mb-6">
      <label class="font-medium">Business name <span class="text-red-500">*</span></label>
      <input v-model="business_name" placeholder="Business name" class="p-2 border rounded" required />
      <label class="font-medium">Business address <span class="text-red-500">*</span></label>
      <input v-model="business_address" placeholder="Business address" class="p-2 border rounded" required />

      <label class="font-medium">Province <span class="text-red-500">*</span></label>
      <Select v-model="province" :options="PROVINCES" optionLabel="label" optionValue="value" placeholder="Select Province" class="p-2 border rounded" required />

      <label class="font-medium">Municipality/City <span class="text-red-500">*</span></label>
      <Select v-model="municipality" :options="cityOptions" optionLabel="label" optionValue="value" placeholder="Select Municipality/City" :disabled="!province" class="p-2 border rounded" required />

      <label class="font-medium">Barangay <span class="text-red-500">*</span></label>
      <Select v-model="barangay" :options="barangayOptions" optionLabel="label" optionValue="value" placeholder="Select Barangay" :disabled="!municipality" class="p-2 border rounded" required />

      <label class="font-medium">Contact no <span class="text-red-500">*</span></label>
      <input v-model="business_contact_no" placeholder="Contact no" class="p-2 border rounded" required />

      <button @click="createFarmer" :disabled="loading" class="bg-green-600 text-white p-2 rounded">
        {{ loading ? 'Saving...' : 'Create Farmer' }}
      </button>
    </div>
  </div>
</template>
