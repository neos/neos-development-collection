==========================
Configure image generation
==========================

Changing output quality of images
=================================

You can change the output quality of generated images within your Settings.yaml.
Set the `quality` to your preferred value (between 0 - very poor and 100 - very good).

.. code-block:: yaml

    Neos:
      Media:
        image:
          defaultOptions:
            'quality': 90


Convert CMYK images into RGB
============================

If you are working with CMYK images and don't like to convert them automatically into RGB for any reason, you can deactivate this within your Settings.yaml:

.. code-block:: yaml

    Neos:
      Media:
        image:
          defaultOptions:
            convertCMYKToRGB: false #default is true


Changed default filter for Image processing
===========================================

If you have configured a Imagine driver that support alternative filter (this the case is you use Imagick or Gmagick), you can select the filter within your Settings.yaml:

.. code-block:: yaml

    Neos:
      Media:
        image:
          defaultOptions:
            resizeFilter: '%\Imagine\Image\ImageInterface::FILTER_UNDEFINED%'

Unfortunately Gd does not support other filters than the default one. A good candidate can be FILTER_BOX or FILTER_CATROOM. You can check the documentation of your image driver for
more information about each filter. Check the \Imagine\Image\ImageInterface to learn which filters are supported by Imagine.

Produce interlaced images
=========================

To generate progressive images you can configure the driver within your Settings.yaml:

.. code-block:: yaml

    Neos:
      Media:
        image:
          defaultOptions:
            interlace: '%\Imagine\Image\ImageInterface::INTERLACE_LINE%'

 Check the \Imagine\Image\ImageInterface to know with mode are supported by Imagine.

Interlacing makes PNG images considerably larger. See the next section to generate progressive JPEG images only.

Different options per image format
==================================

Use `formatOptions` to override the `defaultOptions` for certain formats of the generated image. This generates progressive
JPEG images with a lower quality, while all other formats use the `defaultOptions`:

.. code-block:: yaml

    Neos:
      Media:
        image:
          formatOptions:
            jpg:
              quality: 80
              interlace: '%\Imagine\Image\ImageInterface::INTERLACE_PLANE%'

The key is the file extension in lower case. `jpg` also applies to `jpeg` files, a `jpeg` key is ignored. Options which are
not set for a format are taken from `defaultOptions`. A quality set for a specific thumbnail takes precedence over both.

`formatOptions` supports `quality`, `convertCMYKToRGB`, `interlace` and the save options of the Imagine driver, for example
`jpeg_sampling_factors`. The options `convertFormats` and `resizeFilter` can only be set in `defaultOptions`.
