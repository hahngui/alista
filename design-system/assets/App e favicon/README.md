# App e favicon

- `app_quadrado` — matriz do ícone do app (fundo `brand-plum`, símbolo rosa suave). O sistema operacional recorta a partir dela; mantenha o símbolo no centro. SVG e PNG 180, 192, 512 e 1024 px.
- `app_arredondado`, `app_circular` — recortes prontos para materiais e para a landing, nos mesmos tamanhos.
- `favicon.svg`, `favicon_16px.png`, `favicon_32px.png`, `favicon_48px.png` — desenho próprio para tamanhos pequenos. `UI::head()` já aponta para o SVG, o PNG de 32 px e o `app_quadrado_180px.png` (apple-touch-icon).
- O `favicon.ico` do kit não é aceito pelo armazenamento do sistema; continua no ZIP original, pasta 02_Icones.
