# Translation

The Persian text inside the code is the translation key. English and Arabic `.po` and `.mo` files ship in the `languages` folder; other languages fall back to English.

To add a language:
1. Open `wipi-shop.pot` in a PO editor such as Poedit.
2. Translate and save it as `wipi-shop-<locale>.po`; the `.mo` file is generated with it.
3. Put both files in the `languages` folder.
