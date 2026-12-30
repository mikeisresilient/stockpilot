class InventoryLocation {
  const InventoryLocation({
    required this.id,
    required this.name,
    required this.isDefault,
    required this.status,
    this.code,
    this.address,
  });

  final int id;
  final String name;
  final bool isDefault;
  final String status;
  final String? code;
  final String? address;

  factory InventoryLocation.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid inventory location response.');
    }
    return InventoryLocation(
      id: id,
      name: name,
      isDefault: json['is_default'] == true,
      status: json['status']?.toString() ?? 'active',
      code: json['code']?.toString(),
      address: json['address']?.toString(),
    );
  }
}

class InventoryProduct {
  const InventoryProduct({
    required this.id,
    required this.name,
    required this.sku,
    required this.unit,
    this.barcode,
    this.status = 'active',
  });

  final int id;
  final String name;
  final String sku;
  final String unit;
  final String? barcode;
  final String status;

  factory InventoryProduct.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid inventory product response.');
    }
    return InventoryProduct(
      id: id,
      name: name,
      sku: json['sku']?.toString() ?? '',
      unit: json['unit']?.toString() ?? 'piece',
      barcode: json['barcode']?.toString(),
      status: json['status']?.toString() ?? 'active',
    );
  }
}

class InventoryBalance {
  const InventoryBalance({
    required this.id,
    required this.quantity,
    required this.reorderLevel,
    required this.product,
    required this.location,
  });

  final int id;
  final String quantity;
  final String reorderLevel;
  final InventoryProduct product;
  final InventoryLocation location;

  bool get isLowStock =>
      _quantityMilli(reorderLevel) > 0 &&
      _quantityMilli(quantity) <= _quantityMilli(reorderLevel);

  factory InventoryBalance.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    if (id == null) {
      throw const FormatException('Invalid stock balance response.');
    }
    return InventoryBalance(
      id: id,
      quantity: json['quantity']?.toString() ?? '0.000',
      reorderLevel: json['reorder_level']?.toString() ?? '0.000',
      product: InventoryProduct.fromJson(_asMap(json['product'])),
      location: InventoryLocation.fromJson(_asMap(json['location'])),
    );
  }
}

class InventoryMovement {
  const InventoryMovement({
    required this.id,
    required this.type,
    required this.quantity,
    required this.quantityBefore,
    required this.quantityAfter,
    required this.product,
    required this.location,
    this.reference,
    this.notes,
    this.transferId,
    this.creatorName,
    this.createdAt,
  });

  final int id;
  final String type;
  final String quantity;
  final String quantityBefore;
  final String quantityAfter;
  final InventoryProduct product;
  final InventoryLocation location;
  final String? reference;
  final String? notes;
  final String? transferId;
  final String? creatorName;
  final DateTime? createdAt;

  factory InventoryMovement.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    if (id == null) {
      throw const FormatException('Invalid stock movement response.');
    }
    final creator = _asMapOrNull(json['creator']);
    final createdAt = json['created_at'];
    return InventoryMovement(
      id: id,
      type: json['type']?.toString() ?? 'unknown',
      quantity: json['quantity']?.toString() ?? '0.000',
      quantityBefore: json['quantity_before']?.toString() ?? '0.000',
      quantityAfter: json['quantity_after']?.toString() ?? '0.000',
      product: InventoryProduct.fromJson(_asMap(json['product'])),
      location: InventoryLocation.fromJson(_asMap(json['location'])),
      reference: json['reference']?.toString(),
      notes: json['notes']?.toString(),
      transferId: json['transfer_id']?.toString(),
      creatorName: creator?['name']?.toString(),
      createdAt: createdAt is String ? DateTime.tryParse(createdAt) : null,
    );
  }
}

class InventoryBalancesPage {
  const InventoryBalancesPage({
    required this.items,
    required this.total,
    required this.currentPage,
    required this.lastPage,
  });

  final List<InventoryBalance> items;
  final int total;
  final int currentPage;
  final int lastPage;

  factory InventoryBalancesPage.fromJson(Map<String, dynamic> json) {
    final rawItems = json['data'];
    final meta = _asMapOrNull(json['meta']) ?? const <String, dynamic>{};
    if (rawItems is! List) {
      throw const FormatException('Invalid stock balances response.');
    }
    return InventoryBalancesPage(
      items: rawItems
          .map((item) => InventoryBalance.fromJson(_asMap(item)))
          .toList(growable: false),
      total: _asInt(meta['total']) ?? rawItems.length,
      currentPage: _asInt(meta['current_page']) ?? 1,
      lastPage: _asInt(meta['last_page']) ?? 1,
    );
  }
}

class InventoryMovementsPage {
  const InventoryMovementsPage({
    required this.items,
    required this.total,
    required this.currentPage,
    required this.lastPage,
  });

  final List<InventoryMovement> items;
  final int total;
  final int currentPage;
  final int lastPage;

  factory InventoryMovementsPage.fromJson(Map<String, dynamic> json) {
    final rawItems = json['data'];
    final meta = _asMapOrNull(json['meta']) ?? const <String, dynamic>{};
    if (rawItems is! List) {
      throw const FormatException('Invalid stock movements response.');
    }
    return InventoryMovementsPage(
      items: rawItems
          .map((item) => InventoryMovement.fromJson(_asMap(item)))
          .toList(growable: false),
      total: _asInt(meta['total']) ?? rawItems.length,
      currentPage: _asInt(meta['current_page']) ?? 1,
      lastPage: _asInt(meta['last_page']) ?? 1,
    );
  }
}

class InventoryBalanceQuery {
  const InventoryBalanceQuery({
    required this.businessId,
    this.locationId,
    this.productId,
    this.lowStockOnly = false,
    this.page = 1,
  });

  final int businessId;
  final int? locationId;
  final int? productId;
  final bool lowStockOnly;
  final int page;

  @override
  bool operator ==(Object other) =>
      other is InventoryBalanceQuery &&
      other.businessId == businessId &&
      other.locationId == locationId &&
      other.productId == productId &&
      other.lowStockOnly == lowStockOnly &&
      other.page == page;

  @override
  int get hashCode =>
      Object.hash(businessId, locationId, productId, lowStockOnly, page);
}

class InventoryMovementQuery {
  const InventoryMovementQuery({
    required this.businessId,
    this.locationId,
    this.productId,
    this.type,
    this.page = 1,
  });

  final int businessId;
  final int? locationId;
  final int? productId;
  final String? type;
  final int page;

  @override
  bool operator ==(Object other) =>
      other is InventoryMovementQuery &&
      other.businessId == businessId &&
      other.locationId == locationId &&
      other.productId == productId &&
      other.type == type &&
      other.page == page;

  @override
  int get hashCode =>
      Object.hash(businessId, locationId, productId, type, page);
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }
  throw const FormatException('Invalid object in inventory response.');
}

Map<String, dynamic>? _asMapOrNull(Object? value) {
  if (value == null) return null;
  return _asMap(value);
}

int? _asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}

int _quantityMilli(String value) {
  final parts = value.split('.');
  final whole = int.tryParse(parts.first) ?? 0;
  final fraction = (parts.length > 1 ? parts[1] : '').padRight(3, '0');
  return whole * 1000 + (int.tryParse(fraction.substring(0, 3)) ?? 0);
}
