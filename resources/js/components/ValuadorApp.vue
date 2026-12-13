<script setup>
import { computed, onMounted, reactive, ref } from 'vue';

const form = reactive({
  brand: 'Samsung',
  model: 'Galaxy A16 5G',
  storage: '128 GB',
  damage_description: '',
  lock_status: 'libre',
  asking_price: '',
});

const evaluations = ref([]);
const kpis = ref({
  total_evaluated: 0,
  viable_count: 0,
  avg_margin_pct: 0,
  potential_profit_sum: 0,
});
const currentResult = ref(null);
const loading = ref(false);
const deletingId = ref(null);
const copiedId = ref(null);
const exportingCsv = ref(false);
const errorMsg = ref('');

const searchQuery = ref('');
const verdictFilter = ref('TODOS');
const lockFilter = ref('TODOS');
const formRef = ref(null);

const formatMxn = (val) =>
  new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 0,
  }).format(Number(val || 0));

const isQuoteItem = (item) =>
  Boolean(item?.agent_analysis?.quote_mode) ||
  String(item?.verdict || '').toUpperCase() === 'COTIZAR_OFERTA' ||
  Number(item?.asking_price || 0) === 0;

const lockBadge = (lockStatus) => {
  switch (String(lockStatus || 'libre')) {
    case 'operador':
      return {
        label: 'Operador',
        class: 'bg-sky-500/15 text-sky-300 border-sky-500/30',
      };
    case 'cuenta_google_icloud':
      return {
        label: 'Cuenta',
        class: 'bg-amber-500/15 text-amber-300 border-amber-500/30',
      };
    case 'reporte_imei':
      return {
        label: 'Reporte IMEI',
        class: 'bg-rose-500/15 text-rose-300 border-rose-500/30',
      };
    default:
      return {
        label: 'Libre',
        class: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30',
      };
  }
};

const verdictBadgeClass = (verdict) => {
  const v = String(verdict || '').toUpperCase();
  if (v.includes('COTIZAR')) {
    return 'bg-indigo-500/15 text-indigo-300 border-indigo-500/30';
  }
  if (v.includes('VIABLE') || v.includes('COMPRAR')) {
    return 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30';
  }
  if (v.includes('NEGOCIAR') || v.includes('PARTES')) {
    return 'bg-amber-500/15 text-amber-300 border-amber-500/30';
  }
  return 'bg-rose-500/15 text-rose-300 border-rose-500/30';
};

const verdictFilterOptions = computed(() => [
  { key: 'TODOS', label: 'Todos', count: evaluations.value.length },
  {
    key: 'VIABLES',
    label: 'Viables',
    count: evaluations.value.filter((e) => e.verdict !== 'DESCARTAR').length,
  },
  {
    key: 'COMPRAR_Y_REPARAR',
    label: 'Reparar',
    count: evaluations.value.filter((e) => e.verdict === 'COMPRAR_Y_REPARAR').length,
  },
  {
    key: 'COMPRAR_PARA_PIEZAS',
    label: 'Piezas',
    count: evaluations.value.filter((e) => e.verdict === 'COMPRAR_PARA_PIEZAS').length,
  },
  {
    key: 'COTIZAR_OFERTA',
    label: 'Cotizar',
    count: evaluations.value.filter((e) => e.verdict === 'COTIZAR_OFERTA').length,
  },
  {
    key: 'DESCARTAR',
    label: 'Descartar',
    count: evaluations.value.filter((e) => e.verdict === 'DESCARTAR').length,
  },
]);

const filteredEvaluations = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();

  return evaluations.value.filter((item) => {
    const matchesVerdict =
      verdictFilter.value === 'TODOS' ||
      (verdictFilter.value === 'VIABLES' && item.verdict !== 'DESCARTAR') ||
      item.verdict === verdictFilter.value;

    if (!matchesVerdict) return false;

    const matchesLock =
      lockFilter.value === 'TODOS' || (item.lock_status || 'libre') === lockFilter.value;

    if (!matchesLock) return false;

    if (!q) return true;

    const haystack = [
      item.brand,
      item.model,
      item.storage,
      item.damage_description,
      item.verdict,
    ]
      .filter(Boolean)
      .join(' ')
      .toLowerCase();

    return haystack.includes(q);
  });
});

const hasActiveFilters = computed(
  () => searchQuery.value.trim() !== '' || verdictFilter.value !== 'TODOS' || lockFilter.value !== 'TODOS'
);

const resetFilters = () => {
  searchQuery.value = '';
  verdictFilter.value = 'TODOS';
  lockFilter.value = 'TODOS';
};

const exportCsv = () => {
  if (exportingCsv.value || !evaluations.value.length) return;
  exportingCsv.value = true;

  const params = new URLSearchParams();
  if (searchQuery.value.trim() !== '') params.set('search', searchQuery.value.trim());
  if (verdictFilter.value !== 'TODOS') params.set('verdict', verdictFilter.value);
  if (lockFilter.value !== 'TODOS') params.set('lock_status', lockFilter.value);

  const queryString = params.toString();
  const url = queryString ? `/api/evaluations/export?${queryString}` : '/api/evaluations/export';
  window.location.assign(url);

  setTimeout(() => {
    exportingCsv.value = false;
  }, 1200);
};

const selectEvaluation = (item) => {
  currentResult.value = item;
};

const loadIntoForm = (item) => {
  if (!item) return;
  form.brand = item.brand || '';
  form.model = item.model || '';
  form.storage = item.storage || '';
  form.lock_status = item.lock_status || 'libre';
  form.damage_description = item.damage_description || '';
  form.asking_price = isQuoteItem(item) ? '' : String(item.asking_price ?? '');
  errorMsg.value = '';
  formRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
};

const buildVendorMessage = (item) => {
  const device = `${item.brand} ${item.model}`.trim();
  const offer = `${formatMxn(item.max_recommended_offer)} MXN`;
  const opening = Number(item.agent_analysis?.opening_offer || 0);
  const status = String(item.lock_status || 'libre');

  if (isQuoteItem(item) && opening > 0 && opening < Number(item.max_recommended_offer)) {
    return `Hola, ¿qué tal? Por el ${device} con ese detalle te puedo ofrecer ${formatMxn(opening)} MXN (tope ${offer} según estado físico). ¿Te late?`;
  }
  if (status === 'cuenta_google_icloud' || status === 'reporte_imei') {
    return `Hola, ¿qué tal? Por el ${device} tal como está (con detalle de ${lockBadge(status).label.toLowerCase()}) te puedo ofrecer hasta ${offer} para piezas. ¿Te animas?`;
  }
  if (status === 'operador') {
    return `Hola, ¿qué tal? Considerando que el ${device} tiene bloqueo de operador y el detalle reportado, te puedo ofrecer hasta ${offer}. ¿Te interesa?`;
  }
  return `Hola, ¿qué tal? Por el ${device} con el detalle que comentas, lo máximo que puedo ofrecerte es ${offer}. ¿Te late?`;
};

const copyMaxOffer = async (item) => {
  if (!item) return;
  const text = buildVendorMessage(item);
  try {
    await navigator.clipboard.writeText(text);
    copiedId.value = item.id;
    setTimeout(() => {
      if (copiedId.value === item.id) copiedId.value = null;
    }, 1800);
  } catch {
    errorMsg.value = 'No se pudo copiar al portapapeles.';
  }
};

const fetchEvaluations = async () => {
  const res = await fetch('/api/evaluations');
  if (res.ok) {
    const data = await res.json();
    evaluations.value = data.evaluations || [];
    if (data.kpis) kpis.value = data.kpis;
    if (currentResult.value) {
      const updatedSelected = evaluations.value.find((e) => e.id === currentResult.value.id);
      currentResult.value = updatedSelected || evaluations.value[0] || null;
    } else if (evaluations.value.length > 0) {
      currentResult.value = evaluations.value[0];
    }
  }
};

const submitEvaluation = async () => {
  errorMsg.value = '';
  loading.value = true;
  try {
    const hasAskingPrice = form.asking_price !== '' && form.asking_price !== null;
    const res = await fetch('/api/evaluations', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify({
        ...form,
        asking_price: hasAskingPrice ? Number(form.asking_price) : null,
      }),
    });
    const data = await res.json();
    if (!res.ok) {
      errorMsg.value = data.message || 'Revisa los campos del formulario.';
      return;
    }
    currentResult.value = data;
    await fetchEvaluations();
  } catch {
    errorMsg.value = 'No se pudo conectar con la API.';
  } finally {
    loading.value = false;
  }
};

const deleteEvaluation = async (item) => {
  if (!item?.id || deletingId.value) return;
  errorMsg.value = '';
  deletingId.value = item.id;
  try {
    const res = await fetch(`/api/evaluations/${item.id}`, {
      method: 'DELETE',
      headers: {
        Accept: 'application/json',
      },
    });
    if (!res.ok) {
      errorMsg.value = 'No se pudo eliminar la evaluación.';
      return;
    }
    if (currentResult.value?.id === item.id) {
      currentResult.value = null;
    }
    await fetchEvaluations();
  } catch {
    errorMsg.value = 'Error de red al eliminar la evaluación.';
  } finally {
    deletingId.value = null;
  }
};

onMounted(fetchEvaluations);
</script>

<template>
  <div class="min-h-screen bg-slate-950 text-slate-100 p-6">
    <div class="max-w-6xl mx-auto space-y-6">
      <header class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-800 pb-4">
        <div>
          <h1 class="text-2xl font-bold tracking-tight">Valuador Móvil MX</h1>
          <p class="text-sm text-slate-400">Viabilidad de compra, refacción y reventa en pesos mexicanos</p>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-right">
          <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-xs text-slate-400">Evaluados</div>
            <div class="text-lg font-semibold">{{ kpis.total_evaluated }}</div>
          </div>
          <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-xs text-slate-400">Viables</div>
            <div class="text-lg font-semibold text-emerald-400">{{ kpis.viable_count }}</div>
          </div>
          <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-xs text-slate-400">Margen prom.</div>
            <div class="text-lg font-semibold">{{ kpis.avg_margin_pct }}%</div>
          </div>
          <div class="bg-slate-900 border border-slate-800 rounded-lg px-3 py-2">
            <div class="text-xs text-slate-400">Utilidad est.</div>
            <div class="text-lg font-semibold text-sky-400">{{ formatMxn(kpis.potential_profit_sum) }}</div>
          </div>
        </div>
      </header>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <form
          ref="formRef"
          @submit.prevent="submitEvaluation"
          class="lg:col-span-5 bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4 self-start"
        >
          <h2 class="text-lg font-semibold">Nueva evaluación</h2>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs text-slate-400 mb-1">Marca</label>
              <input v-model="form.brand" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
            </div>
            <div>
              <label class="block text-xs text-slate-400 mb-1">Modelo</label>
              <input v-model="form.model" required class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
            </div>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs text-slate-400 mb-1">Almacenamiento</label>
              <input v-model="form.storage" placeholder="128 GB" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm" />
            </div>
            <div>
              <label class="block text-xs text-slate-400 mb-1">Estado / Bloqueo</label>
              <select v-model="form.lock_status" class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm">
                <option value="libre">Libre</option>
                <option value="operador">Bloqueo de operador</option>
                <option value="cuenta_google_icloud">Cuenta Google / iCloud</option>
                <option value="reporte_imei">Reporte IMEI</option>
              </select>
            </div>
          </div>

          <div>
            <div class="flex items-center justify-between mb-1">
              <label class="text-xs text-slate-400">Precio pedido (MXN)</label>
              <span class="text-[11px] text-indigo-300">Opcional · Déjalo vacío si piden oferta</span>
            </div>
            <input
              v-model="form.asking_price"
              type="number"
              min="0"
              step="any"
              placeholder="Vacío = calcular cuánto ofrecer"
              class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
            />
          </div>

          <div>
            <label class="block text-xs text-slate-400 mb-1">Daño / Estado físico</label>
            <textarea
              v-model="form.damage_description"
              rows="3"
              required
              placeholder="Ej. Pantalla estrellada pero da imagen y táctil, tapa raspada..."
              class="w-full rounded-lg bg-slate-950 border border-slate-700 px-3 py-2 text-sm"
            ></textarea>
          </div>

          <p v-if="errorMsg" class="text-sm text-rose-400">{{ errorMsg }}</p>

          <button
            type="submit"
            :disabled="loading"
            class="w-full rounded-lg bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 py-2.5 font-medium text-sm transition cursor-pointer"
          >
            {{ loading ? 'Evaluando...' : form.asking_price === '' ? 'Calcular oferta sugerida' : 'Calcular viabilidad' }}
          </button>
        </form>

        <div class="lg:col-span-7 space-y-5">
          <div v-if="currentResult" class="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <div class="flex flex-wrap items-center gap-2">
                  <span class="text-xs uppercase tracking-wider text-slate-400">
                    {{ currentResult.brand }} {{ currentResult.model }} ·
                    {{ isQuoteItem(currentResult) ? 'Sin precio pedido' : `Pedido ${formatMxn(currentResult.asking_price)}` }}
                  </span>
                  <span
                    class="px-2 py-0.5 rounded-full text-[11px] font-medium border"
                    :class="lockBadge(currentResult.lock_status).class"
                  >
                    {{ lockBadge(currentResult.lock_status).label }}
                  </span>
                </div>
                <h3 class="text-xl font-bold mt-0.5">{{ currentResult.verdict }}</h3>
              </div>
              <div class="flex items-center gap-2">
                <button
                  type="button"
                  @click="loadIntoForm(currentResult)"
                  class="px-2.5 py-1 rounded-full text-xs font-medium bg-slate-950 hover:bg-slate-800 border border-slate-700 text-slate-300 transition cursor-pointer"
                  title="Cargar en el formulario para contraoferta"
                >
                  Re-evaluar
                </button>
                <span
                  class="px-3 py-1 rounded-full text-xs font-semibold border"
                  :class="verdictBadgeClass(currentResult.verdict)"
                >
                  Riesgo: {{ currentResult.risk_level }}
                </span>
              </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3 flex items-start justify-between gap-2">
                <div>
                  <div class="text-xs text-slate-400">Oferta máx.</div>
                  <div class="text-base font-bold text-emerald-400">{{ formatMxn(currentResult.max_recommended_offer) }}</div>
                </div>
                <button
                  type="button"
                  @click="copyMaxOffer(currentResult)"
                  class="px-2 py-1 rounded text-[11px] bg-slate-900 hover:bg-slate-800 border border-slate-700 text-slate-300 transition cursor-pointer"
                  title="Copiar mensaje de oferta"
                >
                  {{ copiedId === currentResult.id ? 'Copiado' : 'Copiar' }}
                </button>
              </div>
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3">
                <div class="text-xs text-slate-400">Refacción est.</div>
                <div class="text-base font-semibold">{{ formatMxn(currentResult.estimated_part_cost) }}</div>
              </div>
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3">
                <div class="text-xs text-slate-400">Reventa est.</div>
                <div class="text-base font-semibold">{{ formatMxn(currentResult.estimated_resale_price) }}</div>
              </div>
              <div class="bg-slate-950 border border-slate-800 rounded-lg p-3">
                <div class="text-xs text-slate-400">Utilidad / Margen</div>
                <div class="text-base font-semibold">
                  {{ formatMxn(currentResult.projected_net_profit) }} ({{ currentResult.projected_margin_pct }}%)
                </div>
              </div>
            </div>

            <div class="text-sm space-y-1.5 text-slate-300">
              <p><strong class="text-slate-100">Resumen:</strong> {{ currentResult.agent_analysis?.executive_summary }}</p>
              <p><strong class="text-slate-100">Negociación:</strong> {{ currentResult.agent_analysis?.negotiation_tip }}</p>
            </div>

            <div v-if="currentResult.agent_analysis?.salvageable_parts?.length" class="pt-1">
              <div class="text-xs text-slate-400 mb-1.5">Piezas aprovechables</div>
              <div class="flex flex-wrap gap-1.5">
                <span
                  v-for="(part, idx) in currentResult.agent_analysis.salvageable_parts"
                  :key="idx"
                  class="px-2.5 py-1 rounded-md text-xs bg-slate-950 border border-slate-800 text-slate-300"
                >
                  {{ part }}
                </span>
              </div>
            </div>
          </div>

          <div class="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h2 class="text-base font-semibold">
                Evaluaciones recientes
                <span class="text-xs font-normal text-slate-400">
                  ({{ filteredEvaluations.length }} de {{ evaluations.length }})
                </span>
              </h2>
              <div class="flex items-center gap-3">
                <button
                  v-if="hasActiveFilters"
                  type="button"
                  @click="resetFilters"
                  class="text-xs text-indigo-300 hover:text-indigo-200 underline cursor-pointer"
                >
                  Limpiar filtros
                </button>
                <button
                  type="button"
                  @click="exportCsv"
                  :disabled="exportingCsv || !evaluations.length"
                  class="px-2.5 py-1 rounded-md text-xs font-medium bg-slate-950 hover:bg-slate-800 border border-slate-700 text-slate-200 disabled:opacity-40 transition cursor-pointer"
                  title="Descargar historial filtrado en CSV"
                >
                  {{ exportingCsv ? 'Descargando...' : 'Exportar CSV' }}
                </button>
              </div>
            </div>

            <div class="flex flex-col sm:flex-row gap-2">
              <input
                v-model="searchQuery"
                type="text"
                placeholder="Buscar marca, modelo o daño (ej. A56, G71, display)..."
                class="flex-1 rounded-lg bg-slate-950 border border-slate-700 px-3 py-1.5 text-xs placeholder:text-slate-500"
              />
              <select
                v-model="lockFilter"
                class="rounded-lg bg-slate-950 border border-slate-700 px-2.5 py-1.5 text-xs text-slate-200"
              >
                <option value="TODOS">Todos los bloqueos</option>
                <option value="libre">Libre</option>
                <option value="operador">Operador</option>
                <option value="cuenta_google_icloud">Cuenta Google / iCloud</option>
                <option value="reporte_imei">Reporte IMEI</option>
              </select>
            </div>

            <div class="flex flex-wrap gap-1.5">
              <button
                v-for="opt in verdictFilterOptions"
                :key="opt.key"
                type="button"
                @click="verdictFilter = opt.key"
                class="px-2.5 py-1 rounded-full text-xs border transition cursor-pointer"
                :class="
                  verdictFilter === opt.key
                    ? 'bg-indigo-600/25 border-indigo-400/50 text-indigo-200 font-medium'
                    : 'bg-slate-950 border-slate-800 text-slate-400 hover:text-slate-200'
                "
              >
                {{ opt.label }} ({{ opt.count }})
              </button>
            </div>

            <div class="overflow-x-auto">
              <table class="w-full text-sm text-left">
                <thead class="text-xs text-slate-400 border-b border-slate-800">
                  <tr>
                    <th class="py-2 pr-3">Equipo</th>
                    <th class="py-2 px-3">Pedido</th>
                    <th class="py-2 px-3">Oferta máx.</th>
                    <th class="py-2 px-3">Veredicto</th>
                    <th class="py-2 pl-2 text-right">Acciones</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/70">
                  <tr
                    v-for="item in filteredEvaluations"
                    :key="item.id"
                    @click="selectEvaluation(item)"
                    class="cursor-pointer transition hover:bg-slate-800/50"
                    :class="currentResult?.id === item.id ? 'bg-slate-800/70' : ''"
                  >
                    <td class="py-2.5 pr-3 font-medium">
                      <div class="flex flex-wrap items-center gap-1.5">
                        <span>{{ item.brand }} {{ item.model }}</span>
                        <span
                          class="px-1.5 py-0.5 rounded-full text-[10px] font-medium border"
                          :class="lockBadge(item.lock_status).class"
                        >
                          {{ lockBadge(item.lock_status).label }}
                        </span>
                      </div>
                      <span class="block text-xs text-slate-400 truncate max-w-[210px]">{{ item.damage_description }}</span>
                    </td>
                    <td class="py-2.5 px-3 text-slate-300">
                      {{ isQuoteItem(item) ? 'Cotizar' : formatMxn(item.asking_price) }}
                    </td>
                    <td class="py-2.5 px-3 text-emerald-400 font-medium">{{ formatMxn(item.max_recommended_offer) }}</td>
                    <td class="py-2.5 px-3">
                      <span
                        class="px-2 py-0.5 rounded-full text-xs font-semibold border"
                        :class="verdictBadgeClass(item.verdict)"
                      >
                        {{ item.verdict }}
                      </span>
                    </td>
                    <td class="py-2.5 pl-2 text-right whitespace-nowrap space-x-1">
                      <button
                        type="button"
                        @click.stop="loadIntoForm(item)"
                        class="px-2 py-1 rounded-md text-xs text-slate-300 hover:text-indigo-200 hover:bg-indigo-500/10 transition cursor-pointer"
                        title="Cargar en formulario"
                      >
                        Re-evaluar
                      </button>
                      <button
                        type="button"
                        @click.stop="deleteEvaluation(item)"
                        :disabled="deletingId === item.id"
                        class="px-2 py-1 rounded-md text-xs text-slate-400 hover:text-rose-300 hover:bg-rose-500/10 disabled:opacity-40 transition cursor-pointer"
                        title="Eliminar evaluación"
                      >
                        {{ deletingId === item.id ? '...' : 'Eliminar' }}
                      </button>
                    </td>
                  </tr>
                  <tr v-if="!filteredEvaluations.length">
                    <td colspan="5" class="py-4 text-center text-slate-500">
                      {{ evaluations.length ? 'Ningún equipo coincide con los filtros actuales.' : 'Aún no hay evaluaciones registradas.' }}
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
