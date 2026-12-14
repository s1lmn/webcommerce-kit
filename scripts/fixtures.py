"""Office supplier fixture. First import: 200 parent/simple products + 30 variants."""
import csv
import xml.etree.ElementTree as ET
from pathlib import Path

dest = Path(__file__).resolve().parents[1] / 'demo/feeds'
fields = ['sku', 'name', 'price', 'stock', 'category', 'type', 'parent', 'option']
catalog = []
groups = ['Мониторы', 'Свет', 'Кресла']
families = [
    ('Монитор', ['Полюс', 'Эфир', 'Атлас', 'Радиус', 'Берег'], 12800),
    ('Лампа', ['Лучи', 'Круг', 'Зенит', 'Спектр', 'Призма'], 5100),
    ('Кресло', ['Линия', 'Вектор', 'Куб', 'Норд', 'Дуга'], 18200),
]
for i in range(200):
    kind, models, base = families[i%3]
    name = f'{kind} {models[i//3 % 5]} {1 + i//15:02d}'
    price = base + (i//3)*110
    sku = f'NORD-{i+1:03d}'
    category = groups[i%3]
    catalog.append([sku, name, price, 18+i%19, category, 'simple' if i < 190 else 'variable', '', ''])
    if i >= 190:
        for j, option in enumerate(['Графит', 'Лён', 'Зелёный']):
            catalog.append([f'{sku}-{j+1}', f'{name} · {option}', price+j*200, 6+j, category, 'variation', sku, option])
update = [[sku, name, price+300, *rest] for sku, name, price, *rest in catalog[3:23]]
errors = [
    ['', 'Без артикула', 500, 4, 'Кресла', 'simple', '', ''],
    ['NORD-191-X', 'Другая модификация', 600, 3, 'Кресла', 'variation', 'NORD-191', 'Графит'],
    ['NORD-192-X', 'Нет родителя', 600, 3, 'Кресла', 'variation', 'NORD-999', 'Графит'],
    ['NORD-000', 'Отрицательная цена', -50, 3, 'Кресла', 'simple', '', ''],
]
for file, rows in [('catalog',catalog),('update-20',update),('invalid',errors)]:
    with (dest / f'{file}.csv').open('w', encoding='utf-8', newline='') as stream:
        writer = csv.writer(stream, lineterminator='\n')
        writer.writerow(fields)
        writer.writerows(rows)
root = ET.Element('products')
for row in catalog[:3]:
    product = ET.SubElement(root,'product')
    for key,val in zip(fields,row):
        ET.SubElement(product,key).text = str(val)
ET.indent(root)
ET.ElementTree(root).write(dest / 'sample.xml', encoding='utf-8', xml_declaration=True)
root = ET.Element('yml_catalog')
shop = ET.SubElement(root,'shop')
categories = ET.SubElement(shop,'categories')
for n,label in enumerate(groups,1):
    ET.SubElement(categories,'category', id=str(n)).text = label
offers = ET.SubElement(shop,'offers')
for sku, name, price, stock, category, *_ in catalog[:3]:
    entry = ET.SubElement(offers,'offer', id=sku)
    for key,value in [('name',name),('price',price),('count',stock),('categoryId',groups.index(category)+1)]:
        ET.SubElement(entry,key).text=str(value)
ET.indent(root)
ET.ElementTree(root).write(dest / 'sample.yml', encoding='utf-8', xml_declaration=True)
