<?php

declare(strict_types=1);

/**
 * The seeded grocery catalogue.
 *
 * This is data, following the `config/onboarding.php` precedent: changing a
 * product's name or unit should not mean reading control flow. Roughly 40
 * Peruvian staples, each with the canonical `App\Enums\Unit` value it is
 * bought in — the owner-confirmed q2 decision (state.yaml), chosen over a
 * smaller 10-15 item seed and over shipping no catalogue at all.
 *
 * `slug` is the seeder's upsert key (design.md, "The seeded catalogue"). It
 * must stay stable across renames of `name` — renaming "Palta" to
 * "Palta Fuerte" later is a data edit, not a new row, precisely because the
 * slug does not change with it.
 *
 * Nutrition is approximate and per canonical unit, not per 100 g (ADR-0031).
 * `shelf_life_days` is approximate and counts from the pantry lot's acquired_on
 * date; `expires_on` always wins when the user set it (ADR-0035).
 * For `kg` and `l` products the numbers are therefore ten times the familiar
 * per-100-g table; a recipe that declares 200 g converts to 0.2 kg before
 * multiplying. For discrete units (`unidad`, `atado`, `paquete`) the number is
 * per piece, with the usual package size assumed. These values are a planning
 * aid, not a medical or dietary prescription.
 */
return [

    'grocery_category_name' => '🛒 Supermercado',

    // Margen aceptado, por persona y día, entre las calorías del menú y
    // `daily_calorie_target`. Fuera de este porcentaje el día se marca como
    // `exceso` o `deficit` (ADR-0031).
    'day_calorie_tolerance_pct' => 10,

    // Productos que no se usan para dejar sobras de un almuerzo a la cena:
    // son los más delicados de conservar. La lista es por slug del catálogo.
    'leftover_unsafe_slugs' => ['pescado-fresco', 'mariscos'],

    'catalogue' => [
        ['slug' => 'papa-blanca', 'name' => 'Papa blanca', 'unit' => 'kg', 'calories_kcal' => 770, 'protein_g' => 20, 'carbs_g' => 175, 'fat_g' => 1, 'shelf_life_days' => 30],
        ['slug' => 'papa-amarilla', 'name' => 'Papa amarilla', 'unit' => 'kg', 'calories_kcal' => 900, 'protein_g' => 20, 'carbs_g' => 200, 'fat_g' => 1, 'shelf_life_days' => 30],
        ['slug' => 'camote', 'name' => 'Camote', 'unit' => 'kg', 'calories_kcal' => 860, 'protein_g' => 16, 'carbs_g' => 200, 'fat_g' => 1, 'shelf_life_days' => 30],
        ['slug' => 'yuca', 'name' => 'Yuca', 'unit' => 'kg', 'calories_kcal' => 1600, 'protein_g' => 14, 'carbs_g' => 380, 'fat_g' => 3, 'shelf_life_days' => 7],
        ['slug' => 'arroz', 'name' => 'Arroz', 'unit' => 'kg', 'calories_kcal' => 3600, 'protein_g' => 70, 'carbs_g' => 780, 'fat_g' => 8],
        ['slug' => 'azucar', 'name' => 'Azúcar', 'unit' => 'kg', 'calories_kcal' => 4000, 'protein_g' => 0, 'carbs_g' => 1000, 'fat_g' => 0],
        ['slug' => 'sal', 'name' => 'Sal', 'unit' => 'kg', 'calories_kcal' => 0, 'protein_g' => 0, 'carbs_g' => 0, 'fat_g' => 0],
        ['slug' => 'aceite-vegetal', 'name' => 'Aceite vegetal', 'unit' => 'l', 'calories_kcal' => 8000, 'protein_g' => 0, 'carbs_g' => 0, 'fat_g' => 900],
        ['slug' => 'fideos', 'name' => 'Fideos', 'unit' => 'paquete', 'calories_kcal' => 1750, 'protein_g' => 60, 'carbs_g' => 360, 'fat_g' => 7],
        ['slug' => 'lentejas', 'name' => 'Lentejas', 'unit' => 'kg', 'calories_kcal' => 3500, 'protein_g' => 250, 'carbs_g' => 600, 'fat_g' => 10],
        ['slug' => 'frejol', 'name' => 'Frejol', 'unit' => 'kg', 'calories_kcal' => 3300, 'protein_g' => 220, 'carbs_g' => 600, 'fat_g' => 12],
        ['slug' => 'garbanzo', 'name' => 'Garbanzo', 'unit' => 'kg', 'calories_kcal' => 3600, 'protein_g' => 200, 'carbs_g' => 600, 'fat_g' => 60],
        ['slug' => 'pollo-entero', 'name' => 'Pollo entero', 'unit' => 'kg', 'calories_kcal' => 1650, 'protein_g' => 270, 'carbs_g' => 0, 'fat_g' => 60, 'shelf_life_days' => 3],
        ['slug' => 'carne-de-res', 'name' => 'Carne de res', 'unit' => 'kg', 'calories_kcal' => 2500, 'protein_g' => 260, 'carbs_g' => 0, 'fat_g' => 150, 'shelf_life_days' => 3],
        ['slug' => 'carne-de-cerdo', 'name' => 'Carne de cerdo', 'unit' => 'kg', 'calories_kcal' => 2400, 'protein_g' => 270, 'carbs_g' => 0, 'fat_g' => 140, 'shelf_life_days' => 3],
        ['slug' => 'papa-seca', 'name' => 'Papa seca', 'unit' => 'kg', 'calories_kcal' => 3500, 'protein_g' => 50, 'carbs_g' => 800, 'fat_g' => 5],
        ['slug' => 'sillao', 'name' => 'Sillao', 'unit' => 'l', 'calories_kcal' => 530, 'protein_g' => 80, 'carbs_g' => 49, 'fat_g' => 0],
        ['slug' => 'mondongo', 'name' => 'Mondongo', 'unit' => 'kg', 'calories_kcal' => 1000, 'protein_g' => 150, 'carbs_g' => 0, 'fat_g' => 40, 'shelf_life_days' => 2],
        ['slug' => 'oregano', 'name' => 'Orégano', 'unit' => 'paquete', 'calories_kcal' => 50, 'protein_g' => 2, 'carbs_g' => 10, 'fat_g' => 2],
        ['slug' => 'mariscos', 'name' => 'Mariscos', 'unit' => 'kg', 'calories_kcal' => 800, 'protein_g' => 150, 'carbs_g' => 20, 'fat_g' => 10, 'shelf_life_days' => 2],
        ['slug' => 'hierbabuena', 'name' => 'Hierbabuena', 'unit' => 'atado', 'calories_kcal' => 30, 'protein_g' => 1, 'carbs_g' => 5, 'fat_g' => 0, 'shelf_life_days' => 5],
        ['slug' => 'corazon-de-res', 'name' => 'Corazón de res', 'unit' => 'kg', 'calories_kcal' => 1100, 'protein_g' => 180, 'carbs_g' => 0, 'fat_g' => 40, 'shelf_life_days' => 3],
        ['slug' => 'huacatay', 'name' => 'Huacatay', 'unit' => 'atado', 'calories_kcal' => 30, 'protein_g' => 2, 'carbs_g' => 5, 'fat_g' => 0, 'shelf_life_days' => 5],
        ['slug' => 'harina', 'name' => 'Harina', 'unit' => 'kg', 'calories_kcal' => 3600, 'protein_g' => 100, 'carbs_g' => 760, 'fat_g' => 10],
        ['slug' => 'huevos', 'name' => 'Huevos', 'unit' => 'unidad', 'calories_kcal' => 70, 'protein_g' => 6, 'carbs_g' => 0.5, 'fat_g' => 5, 'shelf_life_days' => 21],
        ['slug' => 'leche-evaporada', 'name' => 'Leche evaporada', 'unit' => 'unidad', 'calories_kcal' => 400, 'protein_g' => 20, 'carbs_g' => 30, 'fat_g' => 25, 'shelf_life_days' => 180],
        ['slug' => 'yogur-griego', 'name' => 'Yogur griego', 'unit' => 'unidad', 'calories_kcal' => 120, 'protein_g' => 10, 'carbs_g' => 8, 'fat_g' => 5, 'shelf_life_days' => 14],
        ['slug' => 'queso-fresco', 'name' => 'Queso fresco', 'unit' => 'kg', 'calories_kcal' => 2500, 'protein_g' => 200, 'carbs_g' => 30, 'fat_g' => 180, 'shelf_life_days' => 14],
        ['slug' => 'mantequilla', 'name' => 'Mantequilla', 'unit' => 'unidad', 'calories_kcal' => 1400, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 160, 'shelf_life_days' => 60],
        ['slug' => 'pan', 'name' => 'Pan', 'unit' => 'unidad', 'calories_kcal' => 80, 'protein_g' => 3, 'carbs_g' => 14, 'fat_g' => 1, 'shelf_life_days' => 4],
        ['slug' => 'cebolla-roja', 'name' => 'Cebolla roja', 'unit' => 'kg', 'calories_kcal' => 400, 'protein_g' => 11, 'carbs_g' => 93, 'fat_g' => 1, 'shelf_life_days' => 30],
        ['slug' => 'tomate', 'name' => 'Tomate', 'unit' => 'kg', 'calories_kcal' => 180, 'protein_g' => 9, 'carbs_g' => 39, 'fat_g' => 2, 'shelf_life_days' => 7],
        ['slug' => 'ajo', 'name' => 'Ajo', 'unit' => 'kg', 'calories_kcal' => 1500, 'protein_g' => 60, 'carbs_g' => 330, 'fat_g' => 5, 'shelf_life_days' => 60],
        ['slug' => 'limon', 'name' => 'Limón', 'unit' => 'kg', 'calories_kcal' => 300, 'protein_g' => 7, 'carbs_g' => 90, 'fat_g' => 3, 'shelf_life_days' => 14],
        ['slug' => 'palta', 'name' => 'Palta', 'unit' => 'unidad', 'calories_kcal' => 240, 'protein_g' => 3, 'carbs_g' => 12, 'fat_g' => 22, 'shelf_life_days' => 5],
        ['slug' => 'platano', 'name' => 'Plátano', 'unit' => 'kg', 'calories_kcal' => 890, 'protein_g' => 11, 'carbs_g' => 228, 'fat_g' => 3, 'shelf_life_days' => 5],
        ['slug' => 'platano-de-freir', 'name' => 'Plátano de freír', 'unit' => 'kg', 'calories_kcal' => 1220, 'protein_g' => 13, 'carbs_g' => 320, 'fat_g' => 4, 'shelf_life_days' => 5],
        ['slug' => 'zanahoria', 'name' => 'Zanahoria', 'unit' => 'kg', 'calories_kcal' => 410, 'protein_g' => 9, 'carbs_g' => 96, 'fat_g' => 2, 'shelf_life_days' => 21],
        ['slug' => 'choclo', 'name' => 'Choclo', 'unit' => 'unidad', 'calories_kcal' => 90, 'protein_g' => 3, 'carbs_g' => 19, 'fat_g' => 1, 'shelf_life_days' => 3],
        ['slug' => 'culantro', 'name' => 'Culantro', 'unit' => 'atado', 'calories_kcal' => 20, 'protein_g' => 2, 'carbs_g' => 3, 'fat_g' => 0, 'shelf_life_days' => 5],
        ['slug' => 'perejil', 'name' => 'Perejil', 'unit' => 'atado', 'calories_kcal' => 20, 'protein_g' => 2, 'carbs_g' => 3, 'fat_g' => 0, 'shelf_life_days' => 5],
        ['slug' => 'apio', 'name' => 'Apio', 'unit' => 'atado', 'calories_kcal' => 30, 'protein_g' => 1, 'carbs_g' => 6, 'fat_g' => 0, 'shelf_life_days' => 10],
        ['slug' => 'rocoto', 'name' => 'Rocoto', 'unit' => 'kg', 'calories_kcal' => 300, 'protein_g' => 12, 'carbs_g' => 60, 'fat_g' => 3, 'shelf_life_days' => 10],
        ['slug' => 'aji-amarillo', 'name' => 'Ají amarillo', 'unit' => 'kg', 'calories_kcal' => 350, 'protein_g' => 12, 'carbs_g' => 70, 'fat_g' => 4, 'shelf_life_days' => 10],
        ['slug' => 'pescado-fresco', 'name' => 'Pescado fresco', 'unit' => 'kg', 'calories_kcal' => 1000, 'protein_g' => 200, 'carbs_g' => 0, 'fat_g' => 30, 'shelf_life_days' => 2],
        ['slug' => 'atun-en-lata', 'name' => 'Atún en lata', 'unit' => 'unidad', 'calories_kcal' => 120, 'protein_g' => 25, 'carbs_g' => 0, 'fat_g' => 2, 'shelf_life_days' => 365],
        ['slug' => 'cafe-molido', 'name' => 'Café molido', 'unit' => 'paquete', 'calories_kcal' => 500, 'protein_g' => 20, 'carbs_g' => 80, 'fat_g' => 30],
        ['slug' => 'avena', 'name' => 'Avena', 'unit' => 'paquete', 'calories_kcal' => 1900, 'protein_g' => 65, 'carbs_g' => 330, 'fat_g' => 35],
        ['slug' => 'quinua', 'name' => 'Quinua', 'unit' => 'kg', 'calories_kcal' => 3680, 'protein_g' => 140, 'carbs_g' => 640, 'fat_g' => 60],
        ['slug' => 'manzana', 'name' => 'Manzana', 'unit' => 'kg', 'calories_kcal' => 520, 'protein_g' => 3, 'carbs_g' => 140, 'fat_g' => 2, 'shelf_life_days' => 14],
        ['slug' => 'naranja', 'name' => 'Naranja', 'unit' => 'kg', 'calories_kcal' => 470, 'protein_g' => 9, 'carbs_g' => 117, 'fat_g' => 1, 'shelf_life_days' => 14],
        ['slug' => 'siete-semillas', 'name' => 'Siete semillas molida', 'unit' => 'kg', 'calories_kcal' => 4500, 'protein_g' => 200, 'carbs_g' => 400, 'fat_g' => 300],
        ['slug' => 'soya', 'name' => 'Soya molida', 'unit' => 'kg', 'calories_kcal' => 3500, 'protein_g' => 350, 'carbs_g' => 300, 'fat_g' => 80],
        ['slug' => 'espinaca', 'name' => 'Espinaca', 'unit' => 'atado', 'calories_kcal' => 60, 'protein_g' => 7, 'carbs_g' => 9, 'fat_g' => 1, 'shelf_life_days' => 5],
        ['slug' => 'brocoli', 'name' => 'Brócoli', 'unit' => 'unidad', 'calories_kcal' => 140, 'protein_g' => 11, 'carbs_g' => 26, 'fat_g' => 2, 'shelf_life_days' => 10],
        ['slug' => 'coliflor', 'name' => 'Coliflor', 'unit' => 'unidad', 'calories_kcal' => 150, 'protein_g' => 11, 'carbs_g' => 30, 'fat_g' => 2, 'shelf_life_days' => 10],
        ['slug' => 'zapallito-italiano', 'name' => 'Zapallito italiano', 'unit' => 'kg', 'calories_kcal' => 170, 'protein_g' => 12, 'carbs_g' => 31, 'fat_g' => 3, 'shelf_life_days' => 10],
        ['slug' => 'berenjena', 'name' => 'Berenjena', 'unit' => 'kg', 'calories_kcal' => 250, 'protein_g' => 10, 'carbs_g' => 59, 'fat_g' => 2, 'shelf_life_days' => 10],
        ['slug' => 'vainitas', 'name' => 'Vainitas', 'unit' => 'kg', 'calories_kcal' => 310, 'protein_g' => 18, 'carbs_g' => 70, 'fat_g' => 1, 'shelf_life_days' => 7],
        ['slug' => 'pimiento-rojo', 'name' => 'Pimiento rojo', 'unit' => 'kg', 'calories_kcal' => 260, 'protein_g' => 10, 'carbs_g' => 60, 'fat_g' => 2, 'shelf_life_days' => 10],
        ['slug' => 'col', 'name' => 'Col', 'unit' => 'kg', 'calories_kcal' => 250, 'protein_g' => 13, 'carbs_g' => 58, 'fat_g' => 1, 'shelf_life_days' => 14],
        ['slug' => 'mango', 'name' => 'Mango', 'unit' => 'kg', 'calories_kcal' => 600, 'protein_g' => 8, 'carbs_g' => 150, 'fat_g' => 3, 'shelf_life_days' => 6],
        ['slug' => 'pina', 'name' => 'Piña', 'unit' => 'kg', 'calories_kcal' => 500, 'protein_g' => 5, 'carbs_g' => 130, 'fat_g' => 1, 'shelf_life_days' => 7],
        ['slug' => 'arveja-partida', 'name' => 'Arveja partida', 'unit' => 'kg', 'calories_kcal' => 810, 'protein_g' => 54, 'carbs_g' => 144, 'fat_g' => 4],
        ['slug' => 'jengibre', 'name' => 'Jengibre', 'unit' => 'kg', 'calories_kcal' => 800, 'protein_g' => 18, 'carbs_g' => 178, 'fat_g' => 8, 'shelf_life_days' => 30],
        ['slug' => 'lechuga', 'name' => 'Lechuga', 'unit' => 'unidad', 'calories_kcal' => 45, 'protein_g' => 4, 'carbs_g' => 9, 'fat_g' => 1, 'shelf_life_days' => 5],
        ['slug' => 'miel', 'name' => 'Miel', 'unit' => 'kg', 'calories_kcal' => 3040, 'protein_g' => 0, 'carbs_g' => 824, 'fat_g' => 0],
        ['slug' => 'mostaza', 'name' => 'Mostaza', 'unit' => 'kg', 'calories_kcal' => 660, 'protein_g' => 40, 'carbs_g' => 50, 'fat_g' => 34, 'shelf_life_days' => 180],
        ['slug' => 'papaya', 'name' => 'Papaya', 'unit' => 'kg', 'calories_kcal' => 430, 'protein_g' => 5, 'carbs_g' => 108, 'fat_g' => 2, 'shelf_life_days' => 5],
        ['slug' => 'fresa', 'name' => 'Fresa', 'unit' => 'kg', 'calories_kcal' => 320, 'protein_g' => 7, 'carbs_g' => 77, 'fat_g' => 3, 'shelf_life_days' => 3],
    ],

];
