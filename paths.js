const paths = {
  root: {
    src: 'src',
    dest: 'web'
  },
  styles: {
    files: [
      'src/styles/main.scss',
      'src/styles/calendar.scss',
      'src/styles/admin.scss'
    ],
    src: 'src/styles',
    dest: 'web/assets/css',
    ext: ['sass', 'scss', 'css']
  },
  scripts: {
    files: [
      'src/scripts/main.js',
      'src/scripts/instantsearch-page.js',
    ],
    src: 'src/scripts',
    dest: 'web/assets/js',
    ext: ['js', 'json']
  },
  vendor: [
    'node_modules/lazysizes/lazysizes.js',
  ],
  copy: [
    {
      src: 'node_modules/@fortawesome/fontawesome-free/webfonts/**/*',
      dest: 'web/assets/webfonts'
    }
  ],
  images: {
    src: 'src/images',
    dest: 'web/assets/images',
    ext: ['jpg', 'png', 'svg', 'gif']
  },
  templates: {
    src: 'templates',
    dest: '',
    ext: ['twig', 'html'],
    exclude: ['_layouts', '_includes', '_partials']
  },
  fonts: {
    src: 'src/fonts',
    dest: 'web/assets/fonts',
    ext: ['woff2', 'woff', 'eot', 'ttf', 'svg']
  },
  static: {
    src: 'src/static',
    dest: 'web'
  }
};

module.exports = paths;
