// webpack.config.js
const { VueLoaderPlugin } = require('vue-loader')
const path = require('path');

module.exports = {
  entry: {
    main: path.resolve(__dirname, 'src/scripts/main.js'),
    'instantsearch-page': path.resolve(__dirname, 'src/scripts/instantsearch-page.js'),
  },
  output: {
    filename: '[name].js',
  },
  resolve: {
    extensions: ['*', '.js', '.vue', '.json'],
    alias: {
      'vue': '@vue/runtime-dom',
      'eclipse': path.resolve(__dirname, 'src/scripts/eclipse'),
      'helpers': path.resolve(__dirname, 'src/scripts/helpers'),
      '@': path.resolve(__dirname, 'src'),
    }
  },
  plugins: [
    // make sure to include the plugin!
    new VueLoaderPlugin()
  ],
  module: {
    rules: [
      {
        test: /\.(js|jsx)$/,
        exclude: /(node_modules)/,
        loader: 'babel-loader',
        options: {
          presets: ['@babel/preset-env'],
        },
      },
      {
        test: /\.vue$/,
        use: [
					{
						loader: "vue-loader",
						options: {}
					},
					{
						loader: "vue-svg-inline-loader",
						options: {}
					}
        ]
      },
      {
        test: /\.svg$/,
        loader: 'svg-inline-loader'
      },
      {
        test: /\.css$/,
        use: [
            'vue-style-loader',
            'css-loader'
        ]
      }
    ],
  },
};