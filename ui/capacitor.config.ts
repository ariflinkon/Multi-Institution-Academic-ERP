import type { CapacitorConfig } from '@capacitor/cli'

/**
 * The phone app: the same pages as the website, kept inside the app, with the API of the server in .env.app.
 * The id is also in config/academy.php of the server, and can never change once the app is in a store.
 */
const config: CapacitorConfig = {
  appId: 'net.geckox.academy',
  appName: 'স্কুল, মাদ্রাসা ও কোচিং',
  webDir: 'dist-app',
  backgroundColor: '#F4F6F5',
  plugins: {
    // The app hides it when it knows what to show.
    SplashScreen: { launchAutoHide: false, backgroundColor: '#2A3150' },
    SystemBars: { insetsHandling: 'native', initialViewportFitValueHint: 'cover', style: 'DARK' },
  },
}
export default config
