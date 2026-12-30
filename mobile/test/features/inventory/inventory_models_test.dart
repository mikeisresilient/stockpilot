import 'package:flutter_test/flutter_test.dart';
import 'package:mobile/features/inventory/domain/inventory.dart';

void main() {
  group('InventoryLocation', () {
    test('parses location and default flag', () {
      final location = InventoryLocation.fromJson({
        'id': 4,
        'name': 'Main store',
        'code': 'MAIN',
        'address': 'Ota',
        'is_default': true,
        'status': 'active',
      });
      expect(location.id, 4);
      expect(location.name, 'Main store');
      expect(location.isDefault, isTrue);
    });
  });

  group('InventoryBalance', () {
    test('parses stock balance with product and location', () {
      final balance = InventoryBalance.fromJson({
        'id': 8,
        'quantity': '4.500',
        'reorder_level': '5.000',
        'product': {'id': 2, 'name': 'Water', 'sku': 'WAT-1', 'unit': 'bottle'},
        'location': {
          'id': 4,
          'name': 'Main store',
          'is_default': true,
          'status': 'active',
        },
      });
      expect(balance.quantity, '4.500');
      expect(balance.isLowStock, isTrue);
    });

    test('does not flag low stock when threshold is zero', () {
      final balance = InventoryBalance.fromJson({
        'id': 8,
        'quantity': '0.000',
        'reorder_level': '0.000',
        'product': {'id': 2, 'name': 'Water'},
        'location': {'id': 4, 'name': 'Main store'},
      });
      expect(balance.isLowStock, isFalse);
    });
  });

  group('InventoryMovement', () {
    test('parses immutable movement history fields', () {
      final movement = InventoryMovement.fromJson({
        'id': 19,
        'type': 'receipt',
        'quantity': '2.000',
        'quantity_before': '1.000',
        'quantity_after': '3.000',
        'reference': 'PO-10',
        'created_at': '2026-12-28T10:00:00Z',
        'product': {'id': 2, 'name': 'Water', 'sku': 'WAT-1'},
        'location': {'id': 4, 'name': 'Main store'},
        'creator': {'name': 'Admin'},
      });
      expect(movement.type, 'receipt');
      expect(movement.quantityAfter, '3.000');
      expect(movement.creatorName, 'Admin');
      expect(movement.createdAt, isNotNull);
    });
  });

  test('balance query compares all filter fields', () {
    const first = InventoryBalanceQuery(
      businessId: 1,
      locationId: 2,
      lowStockOnly: true,
    );
    const same = InventoryBalanceQuery(
      businessId: 1,
      locationId: 2,
      lowStockOnly: true,
    );
    const different = InventoryBalanceQuery(
      businessId: 1,
      locationId: 3,
      lowStockOnly: true,
    );
    expect(first, same);
    expect(first.hashCode, same.hashCode);
    expect(first, isNot(different));
  });
}
