"""OpenAPI and route/authorization regression checks; Python 3 + PyYAML + jsonschema."""
from pathlib import Path
import yaml
from jsonschema import Draft202012Validator

root=Path(__file__).resolve().parents[1]
paths=yaml.safe_load((root/'docs/api-v1.yaml').read_text())['paths']
offers=paths['/platform/ai/offers']['get']
offer_write=paths['/platform/ai/offers/{offerKey}']['put']
grant=paths['/platform/ai/workspaces/{workspaceId}/offers/admissions-assistant']
def response(op):return op['responses']['200']['content']['application/json']['schema']
def request(op):return op['requestBody']['content']['application/json']['schema']
def valid(schema,value):
    Draft202012Validator.check_schema(schema)
    assert Draft202012Validator(schema).is_valid(value),value
def invalid(schema,value):
    assert not Draft202012Validator(schema).is_valid(value),value
for operation in [offers,offer_write,grant['get'],grant['put']]:
    assert operation['security']==[{'BearerAuth':[],'TenantSlug':[]}]
    assert '403' in operation['responses']
offer=dict(key='admissions_assistant',title='Admissions assistant',description='Approved FAQ',status='available',enabled=True,implemented=True,monthly_price_paise=499900,revision=1)
valid(response(offers),{'data':[offer]})
valid(response(offer_write),offer)
valid(request(offer_write),dict(enabled=True,monthly_price_paise=499900,revision=1))
for price in [-1,100000001,'499900',0.1]:
    invalid(request(offer_write),dict(enabled=True,monthly_price_paise=price,revision=1))
invalid(request(offer_write),dict(enabled=True,revision=1))
invalid(request(offer_write),dict(enabled=True,monthly_price_paise=0,revision=1,tenant_id=9))
valid(request(grant['put']),dict(enabled=True,expires_at=None,reason='Pilot',revision=0))
invalid(request(grant['put']),dict(enabled=True,reason='',revision=0))
invalid(request(grant['put']),dict(enabled=True,reason='Pilot',revision=-1))
grant_value=dict(enabled=True,allowed=False,offer_enabled=False,eligible=True,expired=False,expires_at=None,reason='Pilot',revision=1)
valid(response(grant['get']),grant_value)
valid(response(grant['put']),grant_value)
plan=response(paths['/learning/companion/plan']['get'])['properties']
assert plan['catalogue']['items']==response(offer_write)
assert plan['admissions_offer']==response(grant['get'])
pub=response(paths['/forms/{formId}/enquiry-publication']['get'])
assert pub['properties']['assistant_allowed']['type']=='boolean'
routes=(root/'app/Config/Routes.php').read_text()
for route in ["get('platform/ai/offers', 'AiControlController::offers'", "put('platform/ai/offers/(:segment)', 'AiControlController::saveOffer/$1'", "get('platform/ai/workspaces/(:num)/offers/admissions-assistant', 'AiControlController::workspaceAdmissionOffer/$1'", "put('platform/ai/workspaces/(:num)/offers/admissions-assistant', 'AiControlController::saveWorkspaceAdmissionOffer/$1'"]:
    assert route in routes,route
print('AI Workforce contract and route checks passed.')
