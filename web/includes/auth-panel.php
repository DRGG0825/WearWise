<?php $isRegister = ($authPanelMode ?? '') === 'register'; ?>
<section class="auth-panel" aria-label="About WearWise">
  <div class="brand">WearWise<span>.</span></div>
  <div class="auth-panel-intro">
    <p class="auth-panel-eyebrow">A MORE CONSIDERED WARDROBE</p>
    <h1><?= $isRegister ? 'Find less.<br>Love more.' : 'Your wardrobe,<br>understood.' ?></h1>
    <p><?= $isRegister ? 'Tell us what feels like you. We will help you discover pieces that match your style.' : 'Discover pieces that fit your style and know when the price is right.' ?></p>
  </div>
  <div class="auth-features" aria-label="Explore WearWise">
    <div><span>01</span><strong>Discover your style</strong><span>✦</span></div>
    <div><span>02</span><strong>Save your favourites</strong><span>♡</span></div>
    <div><span>03</span><strong>Follow price changes</strong><span>↗</span></div>
  </div>
  <div class="auth-panel-footer"><span>STYLE THAT FEELS LIKE YOU</span><span>✦</span></div>
</section>
