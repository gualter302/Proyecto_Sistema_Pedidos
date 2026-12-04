{{-- Mensajes "flash": viven en la sesión solo durante el siguiente request.
     El controlador hace ->with('status', '...') o ->with('error', '...') y aquí se muestran. --}}
@if (session('status'))
    <div role="status" class="rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
        {{ session('status') }}
    </div>
@endif

@if (session('error'))
    <div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
        {{ session('error') }}
    </div>
@endif
