<footer class="site-footer">
  <div class="wrap">
    <div>
      <a class="logo" href="index.php"><span class="logo-main">Khau Galli</span><span class="logo-deva">खाऊ गल्ली</span></a>
      <p class="footer-note">Street food, one trail at a time. Built by Gayatri Bedekar, based on Bite by Bite, a team project with Shreya Sakala and Palak Sanklecha.</p>
    </div>
    <nav class="footer-links" aria-label="Footer">
      <a href="trails.php">Trails</a>
      <a href="food-passport.php">Passport</a>
      <a href="nearby.php">Nearby</a>
      <a href="suggest.php">Suggest a spot</a>
      <a href="cookie-preferences.php">Cookie preferences</a>
    </nav>
  </div>
</footer>
<div class="toast" id="toast" role="status" aria-live="polite"></div>
<script>
function showToast(msg){
  var t = document.getElementById('toast');
  t.textContent = msg; t.classList.add('show');
  clearTimeout(t._h); t._h = setTimeout(function(){ t.classList.remove('show'); }, 2400);
}
</script>
</body>
</html>
