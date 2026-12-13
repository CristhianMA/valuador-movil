# Valuador Móvil MX

Aplicación web full-stack desarrollada para **dmkode** con el fin de evaluar la viabilidad financiera de compra, reparación o recuperación de refacciones de teléfonos móviles usados, dañados o bloqueados en pesos mexicanos (**MXN**). El sistema calcula la oferta máxima recomendada, la utilidad neta proyectada, el margen operativo y una guía de negociación, además de administrar el seguimiento de compras (`Pendiente`, `Comprado`, `Cerrado`), el precio real pagado y la exportación del historial a CSV.

---

## Arquitectura y Stack Tecnológico

* **Backend:** PHP 8.2+, Laravel 12
* **Frontend:** Vue 3 (Composition API), Vite 7, Tailwind CSS
* **Persistencia:** MySQL (base de datos `valuador_movil`) mediante Eloquent ORM y migraciones
* **Entorno local habitual:** Windows con PowerShell (`php artisan serve` y `npm run dev`)

---

## Lógica de Valuación, Bloqueos y Seguimiento

### 1. Modos de evaluación (`POST /api/evaluations`)
* **Con precio pedido (`asking_price` numérico):** evalúa la rentabilidad contra el precio solicitado por el vendedor y asigna un veredicto operativo:
  * `COMPRAR_Y_REPARAR`: el margen tras descontar refacción y mano de obra/riesgo cumple con el umbral objetivo para reventa.
  * `COMPRAR_PARA_PIEZAS`: conviene más recuperar componentes aprovechables que realizar una reparación integral.
  * `DESCARTAR`: el precio pedido supera el tope rentable o deja margen insuficiente frente al riesgo estimado.
* **Sin precio pedido (`asking_price` omitido o vacío):** activa el modo cotización (`COTIZAR_OFERTA`, o `DESCARTAR` si no hay margen rentable), estimando una oferta inicial sugerida (`opening_offer`) y un tope máximo (`max_recommended_offer`).

### 2. Impacto del estado de bloqueo (`lock_status`)
El sistema ajusta el nivel de riesgo (`BAJO`, `MEDIO`, `ALTO`), la estrategia de negociación y el valor de reventa según el estado legal/de cuenta del equipo:
* `libre`: sin bloqueos de red ni cuenta.
* `operador`: bloqueo de carrier; eleva el riesgo a `MEDIO` y ajusta el enfoque comercial.
* `cuenta_google_icloud` y `reporte_imei`: bloqueos críticos que elevan el riesgo a `ALTO`, orientan la oferta a recuperación de piezas (`salvageable_parts`) y fijan en `0.0` la reventa directa como equipo limpio (`estimated_resale_price`).

### 3. Estados de seguimiento de compra (`purchase_status`) y precio pagado (`paid_price`)
Cada evaluación inicia en estado `pendiente` con `paid_price = null` y puede actualizarse mediante `PATCH /api/evaluations/{id}/status`:
* `pendiente`: evaluación abierta en seguimiento; reinicia `paid_price` a `null`.
* `comprado`: registra el monto real pagado en MXN (`paid_price`), tomando el valor enviado o, si se omite, el `max_recommended_offer` de la evaluación.
* `cerrado`: operación concluida sin compra efectiva; reinicia `paid_price` a `null`.

Al actualizar el estado o eliminar un registro, el backend persiste el cambio en MySQL, refresca el modelo y devuelve los KPIs recalculados en la misma respuesta (`total_evaluated`, `viable_count`, `avg_margin_pct` y `potential_profit_sum`).

---

## Filtros y Exportación CSV

La tabla de **Evaluaciones recientes** filtra en cliente por texto libre (marca, modelo, almacenamiento, daño, veredicto o estado de compra), estado de compra (`pendiente`, `comprado`, `cerrado`), bloqueo y veredicto.

El botón **Exportar CSV** (`GET /api/evaluations/export`) aplica los mismos parámetros de consulta (`search`, `verdict`, `lock_status`, `purchase_status`), antepone el **BOM UTF-8 (`\xEF\xBB\xBF`)** para evitar problemas de acentos en Excel y genera un archivo `valuador-movil-evaluaciones-YYYY-MM-DD.csv` con las columnas financieras, de bloqueo, estado de compra y precio pagado.

---

## Instalación y Ejecución Local

1. **Clonar el repositorio e instalar dependencias:**
   ```powershell
   git clone [https://github.com/CristhianMA/valuador-movil.git](https://github.com/CristhianMA/valuador-movil.git)
   cd valuador-movil
   composer install
   npm install
