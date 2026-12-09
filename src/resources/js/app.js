/*
 * Fase 6: Livewire trae su propia copia de Alpine.js. Si además importáramos "alpinejs"
 * (como hacía Breeze) habría DOS Alpine en la página y los componentes fallarían.
 * Por eso importamos ambos desde el paquete de Livewire y Vite los empaqueta juntos.
 * Los x-data de Breeze (menús, dropdowns) siguen funcionando igual.
 */
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';

window.Alpine = Alpine;

Livewire.start();
