import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/products/domain/product.dart';

void main() {
  group('ProductRecord', () {
    test('parses a product and nested category', () {
      final product = ProductRecord.fromJson({
        'id': 7,
        'name': 'Rice',
        'sku': 'PRD-7-RICE',
        'unit': 'kg',
        'cost_price': '1200.00',
        'selling_price': '1500.50',
        'status': 'active',
        'category_id': 2,
        'category': {'name': 'Groceries'},
      });
      expect(product.id, 7);
      expect(product.categoryName, 'Groceries');
      expect(product.sellingPrice, '1500.50');
    });

    test('rejects an invalid product response', () {
      expect(
        () => ProductRecord.fromJson({'name': 'Missing id'}),
        throwsFormatException,
      );
    });
  });

  group('ProductsPage', () {
    test('parses pagination metadata', () {
      final page = ProductsPage.fromJson({
        'data': [
          {'id': 1, 'name': 'Soap', 'sku': 'SOAP', 'selling_price': '500.00'},
        ],
        'meta': {'total': 11, 'current_page': 1, 'last_page': 2},
      });
      expect(page.items, hasLength(1));
      expect(page.total, 11);
      expect(page.lastPage, 2);
    });
  });

  test('ProductQuery equality uses its filter values', () {
    expect(
      const ProductQuery(businessId: 1, search: 'rice', status: 'active'),
      const ProductQuery(businessId: 1, search: 'rice', status: 'active'),
    );
  });
}
