const path = require('path');
const zlib = require('zlib');
const Encore = require('@symfony/webpack-encore');
const { codecovWebpackPlugin } = require('@codecov/webpack-plugin');
const CompressionPlugin = require('compression-webpack-plugin');

if (!Encore.isRuntimeEnvironmentConfigured()) {
  Encore.configureRuntimeEnvironment(process.env.NODE_ENV || 'dev');
}

Encore
  .setOutputPath('web/build/')
  .setPublicPath('/build')
  .addEntry('main', './assets/index.js')
  .addEntry('public', './assets/share.js')
  .splitEntryChunks()
  .enableStimulusBridge('./assets/controllers.json')
  .enableSingleRuntimeChunk()
  .cleanupOutputBeforeBuild()
  .enableBuildNotifications()
  .enableSourceMaps(!Encore.isProduction())
  .enableVersioning(Encore.isProduction())
  .configureBabelPresetEnv((config) => {
    config.modules = false;
    config.useBuiltIns = 'usage';
    config.corejs = '3.23';
  })
  .enableSassLoader()
  .enablePostCssLoader()
  .copyFiles({
    from: './node_modules/mathjax/sre',
    to: 'sre/[path][name].[ext]',
  })
  .addAliases({
    module$: path.resolve(__dirname, 'assets/vendor/node_module_browser_stub.js'),
  })
  .addPlugin(codecovWebpackPlugin({
    enableBundleAnalysis: typeof process.env.CODECOV_TOKEN !== 'undefined',
    bundleName: 'wallabag',
    uploadToken: process.env.CODECOV_TOKEN,
  }));

if (Encore.isProduction()) {
  // Emit precompressed .gz/.br siblings so the web server can serve them
  // directly (Apache mod_rewrite rules in web/.htaccess, nginx gzip_static /
  // brotli_static) instead of compressing on the fly or sending plain bytes.
  Encore
    .addPlugin(new CompressionPlugin({
      filename: '[path][base].gz',
      algorithm: 'gzip',
      test: /\.(js|css|svg|json|txt|map)$/,
      threshold: 1024,
      minRatio: 0.9,
    }))
    .addPlugin(new CompressionPlugin({
      filename: '[path][base].br',
      algorithm: 'brotliCompress',
      compressionOptions: {
        params: { [zlib.constants.BROTLI_PARAM_QUALITY]: 11 },
      },
      test: /\.(js|css|svg|json|txt|map)$/,
      threshold: 1024,
      minRatio: 0.9,
    }));
}

module.exports = Encore.getWebpackConfig();
