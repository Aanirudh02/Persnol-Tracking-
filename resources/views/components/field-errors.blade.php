{{-- Server validation errors for the shared field-by-field validation (resources/js/app.js window.formErrors):
     each message is shown under its own field, on the form that was sent. Included once in each layout. --}}
@if ($errors->any())
    <script type="application/json" id="fe-server">@json(['errors' => $errors->getMessages()])</script>
@endif
