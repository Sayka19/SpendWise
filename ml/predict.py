from pathlib import Path
from model_integrity import load_verified
model,_info=load_verified(Path(__file__).resolve().parent/'models')
while True:
 text=input('Expense description (blank to exit): ').strip()
 if not text: break
 probabilities=model.predict_proba([text])[0]
 i=probabilities.argmax()
 print('Suggested category:',model.classes_[i], '| Model probability:',round(float(probabilities[i]),3))
