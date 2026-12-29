"""Static OpenAPI, routing, test-only guards and schema regression checks."""
from pathlib import Path
import yaml
from jsonschema import Draft202012Validator

root=Path(__file__).resolve().parents[1]
doc=yaml.safe_load((root/'docs/api-v1.yaml').read_text())
paths=doc['paths']
schemas=doc['components']['schemas']
auth=[{'BearerAuth':[],'TenantSlug':[]}]
private=[
    ('/ai/workforce/test-billing','get'),
    ('/ai/workforce/test-checkout','post'),
    ('/platform/ai/workforce/test-billing','get'),
    ('/platform/ai/workforce/test-billing/{orderId}/reconcile','post'),
]
for path,method in private:
    assert paths[path][method]['security']==auth
    assert '403' in paths[path][method]['responses']
assert paths['/webhooks/razorpay/workforce-test']['post']['security']==[]
routes=(root/'app/Config/Routes.php').read_text()
for route in ['ai/workforce/test-billing','ai/workforce/test-checkout','platform/ai/workforce/test-billing','platform/ai/workforce/test-billing/(:num)/reconcile']:
    line=next(l for l in routes.splitlines() if f"'{route}'" in l)
    assert "'filter'=>'apiAuth'" in line
assert "post('webhooks/razorpay/workforce-test', 'AiWorkforceBillingController::webhook');" in routes
schema=paths['/ai/workforce/test-checkout']['post']['requestBody']['content']['application/json']['schema']
v=Draft202012Validator(schema)
quote={'offer_key':'ai_companion','offer_revision':1,'request_key':'test-checkout-1'}
assert v.is_valid(quote)
for key,value in [('tenant_id',1),('amount_paise',100),('mode','live'),('currency','INR')]:
    assert not v.is_valid(dict(quote,**{key:value}))
assert not v.is_valid(dict(quote,offer_revision='1'))
order={'id':1,'tenant_id':1,'workspace':None,'offer_key':'ai_companion','offer_revision':1,'amount_paise':49900,
       'currency':'INR','reference_id':'evw_'+'a'*32,'link_id':'plink_TEST','payment_id':None,'status':'pending',
       'checkout_url':'https://rzp.io/rzp/abc','created_at':'2026-12-29 08:00:00','updated_at':'2026-12-29 08:00:00','paid_at':None,'mode':'test'}
v=Draft202012Validator(schemas['AiWorkforceTestOrder'])
assert v.is_valid(order)
assert not v.is_valid(dict(order,mode='live'))
assert not v.is_valid(dict(order,checkout_url='https://rzp.io.evil.test/x'))
ledger=dict(mode='test',checkout_ready=True,offers=[],data=[order],page=1,has_more=False,totals=dict(orders=1,paid=0,captured_paise=0))
ledger_schema=dict(schemas['AiWorkforceTestLedger'],components={'schemas':schemas})
assert Draft202012Validator(ledger_schema).is_valid(ledger)
service=(root/'app/Services/AiWorkforceTestBilling.php').read_text()
gateway=(root/'app/Services/AiWorkforceRazorpay.php').read_text()
assert 'ai_workspace_entitlements' not in service and 'ai_workforce_workspace_offers' not in service
assert 'rzp_test_' in gateway and 'hash_equals(hash_hmac' in gateway
assert "AiWorkforceRazorpay::link($linkId)" in service
assert "AiWorkforceRazorpay::capturedPaymentId" in service
assert "'follow_location'=>0" in gateway
assert "EDUVERSE_WORKFORCE_RAZORPAY_TEST_ENABLED=0" in (root/'.env.example').read_text()
print('AI Workforce test billing contract checks passed.')
