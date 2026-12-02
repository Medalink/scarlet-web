<x-account.shell title="Privacy" current="/account/privacy">
  <section class="mt-10" id="characters">
    <h2 class="sc-h" style="font-size:34px">Character pages</h2>
    <livewire:account.characters mode="privacy" />
  </section>

  <section class="mt-12" id="claims">
    <h2 class="sc-h" style="font-size:34px">Claimed characters</h2>
    <livewire:account.claims />
  </section>

  <section class="mt-12" id="sharing">
    <h2 class="sc-h" style="font-size:34px">What the app sends</h2>
    <livewire:account.sharing />
  </section>
</x-account.shell>
